<?php

declare(strict_types=1);

namespace App\Service\Heimao;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * 黑貓主體。只放每支 API 都用的連線和契約。
 *
 * 加一支 API：新增一個檔案，再在下面建構子 new 一次。
 * 這個檔案的送出方式不用改。
 *
 * 每一支都有：
 *   fields()        欄位說明、是否必填
 *   transmission()  目前要送的內容，不打黑貓
 *   send()          確認後才送
 */
class Heimao
{
    /** 連線環境。test / prod1 / prod2。不進本文。未設定為 test。 */
    public string $Env = 'test';

    /** 契約客戶代號。String(12)，必填。限 10 碼或 12 碼。環境變數 HEIMAO_CUSTOMER_ID。 */
    public string $CustomerId = '';

    /** 契約客戶授權碼。String(50)，必填。環境變數 HEIMAO_CUSTOMER_TOKEN。 */
    public string $CustomerToken = '';

    /** 連線逾時秒數。環境變數 HEIMAO_TIMEOUT，未設定為 120。 */
    public int $Timeout = 120;

    public ParsingAddress $ParsingAddress;

    public PrintOBT $PrintOBT;

    public PrintOBTByPickingList $PrintOBTByPickingList;

    public PrintOBTByB2S $PrintOBTByB2S;

    public DownloadOBT $DownloadOBT;

    public Call $Call;

    public ReserveAdd $ReserveAdd;

    public ReserveEdit $ReserveEdit;

    public ReserveDelete $ReserveDelete;

    public ReserveQuery $ReserveQuery;

    public OBTStatus $OBTStatus;

    public ParsingMedicalLocation $ParsingMedicalLocation;

    public const VERSION = '1.0.0';

    /** @var array<string, string> */
    public const ENDPOINTS = [
        'test' => 'https://egs.suda.com.tw:8443/api/Egs',
        'prod1' => 'https://api.suda.com.tw/api/Egs',
        'prod2' => 'https://api.suda.net.tw:9443/api/Egs',
    ];

    public function __construct()
    {
        $this->Env = function_exists('env') ? (string) env('HEIMAO_ENV', 'test') : 'test';
        $this->CustomerId = function_exists('env') ? (string) env('HEIMAO_CUSTOMER_ID', '') : '';
        $this->CustomerToken = function_exists('env') ? (string) env('HEIMAO_CUSTOMER_TOKEN', '') : '';
        $this->Timeout = function_exists('env') ? (int) env('HEIMAO_TIMEOUT', 120) : 120;

        $this->ParsingAddress = new ParsingAddress($this);
        $this->PrintOBT = new PrintOBT($this);
        $this->PrintOBTByPickingList = new PrintOBTByPickingList($this);
        $this->PrintOBTByB2S = new PrintOBTByB2S($this);
        $this->DownloadOBT = new DownloadOBT($this);
        $this->Call = new Call($this);
        $this->ReserveAdd = new ReserveAdd($this);
        $this->ReserveEdit = new ReserveEdit($this);
        $this->ReserveDelete = new ReserveDelete($this);
        $this->ReserveQuery = new ReserveQuery($this);
        $this->OBTStatus = new OBTStatus($this);
        $this->ParsingMedicalLocation = new ParsingMedicalLocation($this);
    }

    /**
     * 每支 API 都有的契約欄位。
     *
     * @return array<string, array{required:string,note:string}>
     */
    public function credentialFields(): array
    {
        return [
            'CustomerId' => ['required' => 'Y', 'note' => '契約客戶代號。String(12)，限填 10 碼或 12 碼'],
            'CustomerToken' => ['required' => 'Y', 'note' => '契約客戶授權碼。String(50)'],
        ];
    }

    /**
     * 用預設值補上這次沒寫的鍵。空字串沿用預設。不認識的鍵不送出。
     *
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $given
     * @return array<string, mixed>
     */
    public function fill(array $defaults, array $given): array
    {
        foreach ($given as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }
            if ($value === '' || $value === null) {
                continue;
            }
            $defaults[$key] = $value;
        }

        return $defaults;
    }

    public function ready(): ?string
    {
        if (! isset(self::ENDPOINTS[$this->Env])) {
            return 'HEIMAO_ENV 僅能為 test、prod1、prod2';
        }
        if (trim($this->CustomerId) === '' || trim($this->CustomerToken) === '') {
            return 'HEIMAO_CUSTOMER_ID、HEIMAO_CUSTOMER_TOKEN 尚未設定';
        }

        return null;
    }

    /**
     * 契約通過後送到指定服務。失敗回 ok false，成功回黑貓 JSON。
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function call(string $service, array $body): array
    {
        $error = $this->ready();
        if ($error !== null) {
            return $this->result(false, $error, ['payload' => $body]);
        }

        try {
            return $this->post($service, $body);
        } catch (Throwable $e) {
            return $this->result(false, $e->getMessage(), ['payload' => $body]);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function result(bool $ok, string $message, array $extra = []): array
    {
        return array_merge([
            'version' => self::VERSION,
            'ok' => $ok,
            'message' => $message,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $service, array $payload): array
    {
        $url = $this->url($service);
        $this->log('info', '[Heimao] request', ['url' => $url, 'payload' => $this->hideToken($payload)]);

        try {
            $response = Http::timeout($this->Timeout)->acceptJson()->asJson()->post($url, $payload);
        } catch (Throwable $e) {
            $this->log('error', '[Heimao] connection failure', ['url' => $url, 'error' => $e->getMessage()]);
            throw new RuntimeException('黑貓 API 連線失敗：'.$e->getMessage(), 0, $e);
        }

        $body = $response->json();
        $this->log('info', '[Heimao] response', ['url' => $url, 'status' => $response->status(), 'body' => $body]);

        if (! $response->successful()) {
            throw new RuntimeException(
                '黑貓 API HTTP 失敗：'.$response->status().' / '.($body['Message'] ?? $response->body())
            );
        }
        if (! is_array($body)) {
            throw new RuntimeException('黑貓 API 回應非 JSON：'.$response->body());
        }

        return $body;
    }

    /**
     * 下載託運單。成功時 binary 是 PDF，失敗回 ok false。
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function download(string $service, array $body): array
    {
        $error = $this->ready();
        if ($error !== null) {
            return $this->result(false, $error, ['payload' => $body]);
        }

        $url = $this->url($service);
        $this->log('info', '[Heimao] download', ['url' => $url, 'payload' => $this->hideToken($body)]);

        try {
            $response = Http::timeout($this->Timeout)->acceptJson()->asJson()->post($url, $body);
        } catch (Throwable $e) {
            $this->log('error', '[Heimao] connection failure', ['url' => $url, 'error' => $e->getMessage()]);

            return $this->result(false, '黑貓 API 連線失敗：'.$e->getMessage(), ['payload' => $body]);
        }

        $type = strtolower((string) $response->header('Content-Type'));
        $isFile = $response->successful() && (str_contains($type, 'pdf') || str_contains($type, 'octet-stream'));
        if ($isFile) {
            return $this->result(true, 'OK', [
                'binary' => $response->body(),
                'payload' => $body,
            ]);
        }

        $json = $response->json();
        $message = is_array($json) ? (string) ($json['Message'] ?? '下載失敗') : '下載失敗';

        return $this->result(false, $message, ['payload' => $body]);
    }

    private function url(string $service): string
    {
        return rtrim(self::ENDPOINTS[$this->Env], '/').'/'.ltrim($service, '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function hideToken(array $payload): array
    {
        if (isset($payload['CustomerToken'])) {
            $payload['CustomerToken'] = '***';
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $level, string $message, array $context = []): void
    {
        if (! class_exists(Log::class)) {
            return;
        }

        Log::log($level, $message, $context);
    }
}
