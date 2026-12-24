<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 查詢託運單貨態 OBTStatus。單次最多 10 筆。同一單號約每 2 小時才能再查。
 */
class OBTStatus
{
    public const SERVICE = 'OBTStatus';

    /**
     * 託運單號。字串陣列，最多 10 筆。
     *
     * @var list<string>
     */
    public array $OBTNumbers = [];

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'OBTNumbers' => ['required' => 'Y', 'note' => '託運單號。字串陣列，單次最多 10 筆。正物流與逆物流都可查。同一單號約每 2 小時一次'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        $numbers = [];
        foreach ($this->OBTNumbers as $number) {
            $number = trim((string) $number);
            if ($number !== '') {
                $numbers[] = $number;
            }
        }

        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'OBTNumbers' => $numbers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if ($body['OBTNumbers'] === []) {
            return $this->heimao->result(false, 'OBTNumbers 為必填', ['payload' => $body]);
        }
        if (count($body['OBTNumbers']) > 10) {
            return $this->heimao->result(false, 'OBTNumbers 單次最多 10 筆', ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $message = (string) ($resp['Message'] ?? '');
        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, $message, [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'no_status' => str_contains($message, '無貨態'),
            'items' => $this->items(is_array($resp) ? $resp : []),
            'payload' => $body,
        ]);
    }

    /**
     * @param  array<string, mixed>  $resp
     * @return list<array<string, mixed>>
     */
    private function items(array $resp): array
    {
        $items = [];
        foreach ($resp['Data']['OBTs'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $items[] = [
                'obt_number' => (string) ($row['OBTNumber'] ?? ''),
                'order_id' => (string) ($row['OrderId'] ?? ''),
                'status_id' => (string) ($row['StatusId'] ?? ''),
                'status_name' => (string) ($row['StatusName'] ?? ''),
                'station_name' => (string) ($row['StationName'] ?? ''),
                'status_at' => (string) ($row['CreateDateTime'] ?? ''),
                'history' => is_array($row['StatusList'] ?? null) ? $row['StatusList'] : [],
            ];
        }

        return $items;
    }
}
