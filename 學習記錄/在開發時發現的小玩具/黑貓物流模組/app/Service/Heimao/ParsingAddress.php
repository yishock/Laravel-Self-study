<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 查詢郵號。
 *
 * 使用層只填這兩個：
 *   $heimao->ParsingAddress->PostType = '01';
 *   $heimao->ParsingAddress->Addresses = ['台北市重陽路200號', '新北市新店區中興路三段1號'];
 *
 * 看要送什麼：transmission()
 * 確認後再送：send()
 */
class ParsingAddress
{
    /** 黑貓的服務名稱，接在網址最後。 */
    public const SERVICE = 'ParsingAddress';

    /**
     * 郵號格式。可不填，沒填送 01。
     * 01 預設，例 12-017-73-C
     * 02 有 + 號、BASE 和郵號，沒理貨碼，例 +1201773
     * 03 郵號和理貨碼，例 01773C
     * 04 只有 BASE，例 12
     * 05 只有郵號，沒理貨碼，例 01773
     */
    public string $PostType = '01';

    /**
     * 要查的地址。直接丟字串，最多 100 筆。
     * 送出時模組會把每一筆包成 Search。
     *
     * @var list<string>
     */
    public array $Addresses = [];

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * 這支要傳的欄位。required 為 Y 必填、N 選填。
     *
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'PostType' => ['required' => 'N', 'note' => '郵號格式。String(2)。01 預設 12-017-73-C／02 +號與 BASE 例 +1201773／03 郵號加理貨碼 例 01773C／04 只有 BASE 例 12／05 只有郵號 例 01773。沒填送 01'],
            'Addresses' => ['required' => 'Y', 'note' => '要查的地址。字串陣列，最多 100 筆。送出時每一筆包成 Search。Search 為 String(100)'],
        ]);
    }

    /**
     * 這次要送給黑貓的內容。不打黑貓。
     *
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
     * 送到黑貓。
     *
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        $error = $this->problem($body);
        if ($error !== null) {
            return $this->heimao->result(false, $error, ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '查詢失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'addresses' => $this->results($resp),
            'payload' => $body,
        ]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function problem(array $body): ?string
    {
        if (! in_array($body['PostType'], ['01', '02', '03', '04', '05'], true)) {
            return 'PostType 僅能為 01、02、03、04、05';
        }
        if ($body['Addresses'] === []) {
            return 'Addresses 為必填';
        }
        if (count($body['Addresses']) > 100) {
            return 'Addresses 最多 100 筆';
        }
        foreach ($body['Addresses'] as $index => $row) {
            if (trim((string) ($row['Search'] ?? '')) === '') {
                return 'Addresses 第 '.($index + 1).' 筆為必填';
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $resp
     * @return list<array{search:string,post_number:string,zipcode:string,deliverable:bool}>
     */
    private function results(array $resp): array
    {
        $rows = [];
        foreach ($resp['Data']['Addresses'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $postNumber = (string) ($row['PostNumber'] ?? '');
            $deliverable = $postNumber !== '' && $postNumber !== 'X';
            $digits = preg_replace('/[^0-9A-Z]/i', '', $postNumber);
            $rows[] = [
                'search' => (string) ($row['Search'] ?? ''),
                'post_number' => $postNumber,
                'zipcode' => $deliverable ? strtoupper(substr((string) $digits, -6)) : '',
                'deliverable' => $deliverable,
            ];
        }

        return $rows;
    }
}
