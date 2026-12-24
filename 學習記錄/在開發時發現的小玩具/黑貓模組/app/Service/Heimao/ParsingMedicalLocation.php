<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 查詢醫藥郵號及據點 ParsingMedicalLocation。
 * 用法和查詢郵號相同，PostType 只有 01 到 03。回應多據點名稱。
 */
class ParsingMedicalLocation
{
    public const SERVICE = 'ParsingMedicalLocation';

    /** 01 預設／02 有 + 號與 BASE／03 郵號和理貨碼。沒填送 01。 */
    public string $PostType = '01';

    /**
     * 要查的地址。字串陣列，最多 100 筆。
     *
     * @var list<string>
     */
    public array $Addresses = [];

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'PostType' => ['required' => 'N', 'note' => '郵號格式。String(2)。01 預設／02 有 + 號與 BASE，例 +1201773／03 郵號和理貨碼，例 01773C。沒有 04、05'],
            'Addresses' => ['required' => 'Y', 'note' => '要查的地址。字串陣列，最多 100 筆。送出時每一筆包成 Search。Search 為 String(100)'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        $addresses = [];
        foreach ($this->Addresses as $address) {
            $addresses[] = ['Search' => trim((string) $address)];
        }

        $postType = trim($this->PostType);

        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'PostType' => $postType === '' ? '01' : $postType,
            'Addresses' => $addresses,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if (! in_array($body['PostType'], ['01', '02', '03'], true)) {
            return $this->heimao->result(false, 'PostType 僅能為 01、02、03', ['payload' => $body]);
        }
        if ($body['Addresses'] === []) {
            return $this->heimao->result(false, 'Addresses 為必填', ['payload' => $body]);
        }
        if (count($body['Addresses']) > 100) {
            return $this->heimao->result(false, 'Addresses 最多 100 筆', ['payload' => $body]);
        }
        foreach ($body['Addresses'] as $index => $row) {
            if (trim((string) ($row['Search'] ?? '')) === '') {
                return $this->heimao->result(false, 'Addresses 第 '.($index + 1).' 筆為必填', ['payload' => $body]);
            }
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $rows = [];
        foreach ($resp['Data']['Addresses'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $postNumber = (string) ($row['PostNumber'] ?? '');
            $rows[] = [
                'search' => (string) ($row['Search'] ?? ''),
                'post_number' => $postNumber,
                'post_code_name' => (string) ($row['PostCodeName'] ?? ''),
                'deliverable' => $postNumber !== '',
            ];
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '查詢失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'addresses' => $rows,
            'payload' => $body,
        ]);
    }
}
