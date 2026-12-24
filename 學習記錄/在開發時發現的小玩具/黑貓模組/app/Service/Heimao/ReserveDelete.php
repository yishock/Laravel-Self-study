<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 逆物流刪除 ReserveDelete。
 * 預約 D+1 取件時，D 日 16:30 後不能刪。
 */
class ReserveDelete
{
    public const SERVICE = 'ReserveDelete';

    /** 託運單號。String(12)。必填。 */
    public string $OBTNumber = '';

    public function __construct(protected Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。String(12)。D+1 取件者，D 日 16:30 後不能刪'],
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
        return $this->simple('OBTNumber 為必填');
    }

    /**
     * @return array<string, mixed>
     */
    protected function simple(string $missing): array
    {
        $body = $this->transmission();
        if ($body['OBTNumber'] === '') {
            return $this->heimao->result(false, $missing, ['payload' => $body]);
        }

        $resp = $this->heimao->call(static::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'payload' => $body,
        ]);
    }
}
