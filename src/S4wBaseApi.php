<?php

namespace Flytachi\Winter\S4w;

use CURLFile;
use Flytachi\Winter\Cast\Common\CastHeader;
use Flytachi\Winter\Cast\Stereotype\ApiService;

abstract class S4wBaseApi extends ApiService
{
    abstract protected static function baseUrl(): string;

    abstract protected static function token(): string;

    protected static function instance(): string
    {
        return '';
    }

    protected static function headers(): CastHeader
    {
        return CastHeader::instance()
            ->authBearer(static::token())
            ->json();
    }

    /**
     * @return array<{
     *      name: string,
     *      public: bool
     *  }>
     */
    public static function sectionList(): array
    {
        $response = static::get('api/files/sections')
            ->throwOnError()
            ->send(static::client());
        return static::tryResult($response, 'list') ?: [];
    }

    /**
     * @return PResult<S4wFile>
     */
    public static function fileList(
        int $limit = 20,
        int $page = 1,
        string $section = '',
        string $search = '',
    ): PResult {
        $response = static::get('api/files')
            ->throwOnError()
            ->withQueryParam('limit', $limit)
            ->withQueryParam('page', $page);
        if (!empty($section)) {
            $response = $response->withQueryParam('section', $section);
        }
        if (!empty($search)) {
            $response = $response->withQueryParam('search', $search);
        }
        $response = $response->send(static::client());

        $result = static::tryResult($response);

        return new PResult(
            meta: new PMeta(
                ...$result['meta'],
            ),
            data: array_map(
                fn(array $item) => S4wFile::fromArray($item),
                $result['data']
            )
        );
    }

    public static function fileUpload(
        string $filePath,
        string $name = '',
        string $section = '',
        ?int $compress = null,
        bool $webp = false
    ): S4wFile {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \InvalidArgumentException("File not found or not readable: {$filePath}");
        }
        if ($compress !== null && ($compress < 0 || $compress > 100)) {
            throw new \InvalidArgumentException('Compress value must be between 0 and 100');
        }

        $data = ['file' => new CURLFile($filePath)];
        if (!empty($name)) {
            $data['name'] = $name;
        }
        if (!empty($section)) {
            $data['section'] = $section;
        }
        if ($compress !== null) {
            $data['compress'] = $compress;
        }
        $data['webp'] = $webp;

        $response = static::post('api/files')
            ->withMultipartBody($data)
            ->send(static::client());
        return S4wFile::fromArray(static::tryResult($response));
    }

    public static function fileGet(string $id): S4wFile
    {
        $response = static::get('api/files/' . $id)
            ->send(static::client());
        return S4wFile::fromArray(static::tryResult($response));
    }

    public static function fileDelete(string $id): void
    {
        static::delete('api/files/' . $id)
            ->send(static::client());
    }

    /**
     * @param string ...$ids
     * @return array<string, S4wUrls>
     */
    public static function generateUrls(string ...$ids): array
    {
        $base = rtrim(static::baseUrl(), '/');
        $instance = static::instance();
        if (empty($instance)) {
            throw new \InvalidArgumentException('Instance is required');
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = new S4wUrls(
                privateUrl: $base . '/p/' . $id,
                publicUrl: $base . '/o/' . $instance . '/' . $id
            );
        }
        return $result;
    }

    /**
     * @param string $section
     * @param string ...$ids
     * @return array<string, S4wUrls>
     */
    public static function generateSectionUrls(string $section, string ...$ids): array
    {
        $base = rtrim(static::baseUrl(), '/');
        $instance = static::instance();
        if (empty($instance)) {
            throw new \InvalidArgumentException('Instance is required');
        }

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = new S4wUrls(
                privateUrl: $base . '/p/' . $section . '/' . $id,
                publicUrl: $base . '/o/' . $instance . '/' . $section . '/' . $id
            );
        }
        return $result;
    }

    /**
     * Сквозное проксирование приватного файла s4w клиенту (curl → php://output).
     *
     * Тянет /p/[section/]{id} под мастер-токеном инстанса и стримит тело чанками
     * прямо в выход — без буфера в памяти и без temp-файла. Прокидывает статус
     * (200/206/304), безопасный whitelist заголовков и клиентский Range (seek).
     *
     * Метод сам пишет ответ и завершает процесс (exit). Поэтому:
     *   - вызывать ТОЛЬКО после проверки прав текущего пользователя на файл;
     *   - S4W_TOKEN наружу не уходит — он только в server-to-server запросе;
     *   - работает под PHP-FPM (под Swoole так нельзя: там нет exit/echo-вывода).
     */
    public static function streamPrivate(string $id, string $section = ''): never
    {
        $path = 'p/' . ($section !== '' ? rawurlencode($section) . '/' : '') . rawurlencode($id);
        $url  = rtrim(static::baseUrl(), '/') . '/' . $path;

        // Снимаем сжатие/буферизацию — иначе тело не пойдёт чанками.
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $reqHeaders = ['Authorization: Bearer ' . static::token()];
        // Прокидываем Range клиента → s4w (seek по видео, докачка).
        if (!empty($_SERVER['HTTP_RANGE'])) {
            $reqHeaders[] = 'Range: ' . $_SERVER['HTTP_RANGE'];
        }

        $status  = 0;
        $sent    = false; // отправили ли уже статус/заголовки клиенту
        $allowed = [
            'content-type', 'content-length', 'content-disposition',
            'content-range', 'accept-ranges', 'etag', 'last-modified', 'cache-control',
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => $reqHeaders,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => function ($c, $header) use (&$status, &$sent, $allowed) {
                $len  = strlen($header);
                $line = trim($header);

                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                    $status = (int) $m[1];     // статусная строка ответа s4w
                    return $len;
                }
                if ($line === '') {            // конец блока заголовков
                    if (in_array($status, [200, 206, 304], true)) {
                        http_response_code($status);
                        $sent = true;
                    }
                    return $len;
                }
                if (in_array($status, [200, 206, 304], true)) {
                    $name = strtolower(trim(strstr($line, ':', true) ?: ''));
                    if (in_array($name, $allowed, true)) {
                        header($line, true);   // прокидываем безопасный whitelist
                    }
                }
                return $len;
            },
            CURLOPT_WRITEFUNCTION  => function ($c, $chunk) use (&$sent) {
                if ($sent) {                   // тело — только при успешном статусе
                    echo $chunk;
                    flush();
                }
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        $err = curl_errno($ch);

        // Заголовки не ушли → s4w вернул не 200/206/304 или сеть упала.
        // Детали upstream наружу не раскрываем: 404 для «нет файла», 502 для сбоя.
        if (!$sent) {
            http_response_code($err !== 0 ? 502 : 404);
            header('Content-Type: application/json');
            echo json_encode(['error' => $err !== 0 ? 'upstream unavailable' : 'file not found']);
        }

        exit;
    }
}
