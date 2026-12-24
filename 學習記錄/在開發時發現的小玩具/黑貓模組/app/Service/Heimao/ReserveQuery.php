<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 逆物流單筆查詢 ReserveQuery。
 * 回應 Status：01 未送出集貨，可改可刪。99 已送出集貨，不能改不能刪。
 */
class ReserveQuery
{
    public const SERVICE = 'ReserveQuery';

    /** 託運單號。String(12)。必填。 */
    public string $OBTNumber = '';

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。String(12)'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'OBTNumber' => trim($this->OBTNumber),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if ($body['OBTNumber'] === '') {
            return $this->heimao->result(false, 'OBTNumber 為必填', ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';
        $order = is_array($resp['Data']['Order'] ?? null) ? $resp['Data']['Order'] : [];

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '查詢失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'order' => $order,
            'payload' => $body,
        ]);
    }
}
