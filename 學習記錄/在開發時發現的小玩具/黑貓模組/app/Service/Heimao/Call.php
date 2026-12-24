<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 呼叫黑貓 Call。每個收貨點每日一次，不能指定收貨時間。
 */
class Call
{
    public const SERVICE = 'Call';

    /** 契約客戶名稱。String(30)。必填，允許空白。 */
    public string $CustomerName = '';

    /** 聯絡人姓名。String(30)。必填。 */
    public string $ContactName = '';

    /** 聯絡人性別。選填。01 男性／02 女性。 */
    public string $ContactGender = '';

    /** 電話區碼。String(4)。允許空白。與手機擇一。 */
    public string $ContactTelArea = '';

    /** 電話號碼。String(8)。允許空白。與手機擇一。 */
    public string $ContactTelNumber = '';

    /** 電話分機。String(8)。允許空白。 */
    public string $ContactTelExt = '';

    /** 聯絡人手機。String(10)。允許空白，有值須 09 開頭。與電話擇一。 */
    public string $ContactMobile = '';

    /** 聯絡人地址。String(120)。必填。 */
    public string $ContactAddress = '';

    /** 常溫件數。必填。 */
    public int $NormalQuantity = 0;

    /** 冷藏件數。必填。 */
    public int $ColdQuantity = 0;

    /** 冷凍件數。必填。 */
    public int $FreezeQuantity = 0;

    /** 是否先電聯。Y／N。必填。 */
    public string $IsContact = 'N';

    /** 是否帶推車。Y／N。必填。 */
    public string $IsTrolley = 'N';

    /** 備註。String(100)。選填。 */
    public string $Memo = '';

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        return array_merge($this->heimao->credentialFields(), [
            'CustomerName' => ['required' => 'Y', 'note' => '契約客戶名稱。String(30)。允許空白'],
            'ContactName' => ['required' => 'Y', 'note' => '聯絡人姓名。String(30)'],
            'ContactGender' => ['required' => 'N', 'note' => '聯絡人性別。01 男性／02 女性'],
            'ContactTelArea' => ['required' => 'Y', 'note' => '電話區碼。String(4)，1 到 4 碼數字。允許空白。與手機擇一'],
            'ContactTelNumber' => ['required' => 'Y', 'note' => '電話號碼。String(8)。允許空白。與手機擇一'],
            'ContactTelExt' => ['required' => 'Y', 'note' => '電話分機。String(8)。允許空白'],
            'ContactMobile' => ['required' => 'Y', 'note' => '聯絡人手機。String(10)。允許空白，有值須 09 開頭。與電話擇一'],
            'ContactAddress' => ['required' => 'Y', 'note' => '聯絡人地址。String(120)'],
            'NormalQuantity' => ['required' => 'Y', 'note' => '常溫出貨件數。整數'],
            'ColdQuantity' => ['required' => 'Y', 'note' => '冷藏出貨件數。整數'],
            'FreezeQuantity' => ['required' => 'Y', 'note' => '冷凍出貨件數。整數'],
            'IsContact' => ['required' => 'Y', 'note' => '是否需要先電聯。Y／N'],
            'IsTrolley' => ['required' => 'Y', 'note' => '是否需要帶推車。Y／N'],
            'Memo' => ['required' => 'N', 'note' => '備註。String(100)'],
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
            'CustomerName' => $this->CustomerName,
            'ContactName' => $this->ContactName,
            'ContactGender' => $this->ContactGender,
            'ContactTelArea' => $this->ContactTelArea,
            'ContactTelNumber' => $this->ContactTelNumber,
            'ContactTelExt' => $this->ContactTelExt,
            'ContactMobile' => $this->ContactMobile,
            'ContactAddress' => $this->ContactAddress,
            'NormalQuantity' => $this->NormalQuantity,
            'ColdQuantity' => $this->ColdQuantity,
            'FreezeQuantity' => $this->FreezeQuantity,
            'IsContact' => trim($this->IsContact) === '' ? 'N' : trim($this->IsContact),
            'IsTrolley' => trim($this->IsTrolley) === '' ? 'N' : trim($this->IsTrolley),
            'Memo' => $this->Memo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if (trim($body['ContactName']) === '') {
            return $this->heimao->result(false, 'ContactName 為必填', ['payload' => $body]);
        }
        if (trim($body['ContactAddress']) === '') {
            return $this->heimao->result(false, 'ContactAddress 為必填', ['payload' => $body]);
        }
        if (trim($body['ContactTelNumber']) === '' && trim($body['ContactMobile']) === '') {
            return $this->heimao->result(false, '聯絡人電話、手機擇一必填', ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '呼叫失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'payload' => $body,
        ]);
    }
}
