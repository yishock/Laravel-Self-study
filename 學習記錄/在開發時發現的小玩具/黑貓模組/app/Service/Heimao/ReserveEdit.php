<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 逆物流修改 ReserveEdit。
 * 託運單號放外層。是否到付不能改。D 日 16:30 後不能改 D+1 的預約。
 */
class ReserveEdit
{
    public const SERVICE = 'ReserveEdit';

    /** 要修改的託運單號。String(12)。必填。 */
    public string $OBTNumber = '';

    /**
     * 單筆訂單。沒有 OBTNumber。IsFreight 要帶原值，黑貓不允許改這個欄位。
     *
     * @var array<string, mixed>
     */
    public array $Order = [];

    /** @var array<string, array{required:string,note:string,default:string}> */
    private const ORDER_FIELDS = [
        'OrderId' => ['required' => 'N', 'note' => '契約客戶訂單編號。String(35)', 'default' => ''],
        'Thermosphere' => ['required' => 'Y', 'note' => '溫層。0001 常溫／0002 冷藏／0003 冷凍', 'default' => ''],
        'Spec' => ['required' => 'Y', 'note' => '規格。0001 60cm／0002 90cm／0003 120cm／0004 150cm', 'default' => ''],
        'RecipientName' => ['required' => 'Y', 'note' => '收件人姓名。String(30)', 'default' => ''],
        'RecipientTel' => ['required' => 'Y', 'note' => '收件人電話。允許空白。與手機擇一', 'default' => ''],
        'RecipientMobile' => ['required' => 'Y', 'note' => '收件人手機。允許空白。與電話擇一', 'default' => ''],
        'RecipientAddress' => ['required' => 'Y', 'note' => '收件人地址。String(120)', 'default' => ''],
        'SenderName' => ['required' => 'Y', 'note' => '寄件人姓名。String(30)', 'default' => ''],
        'SenderTel' => ['required' => 'Y', 'note' => '寄件人電話。允許空白。與手機擇一', 'default' => ''],
        'SenderMobile' => ['required' => 'Y', 'note' => '寄件人手機。允許空白。與電話擇一', 'default' => ''],
        'SenderAddress' => ['required' => 'Y', 'note' => '寄件人地址。String(120)', 'default' => ''],
        'TakeDate' => ['required' => 'Y', 'note' => '取件日期。yyyyMMdd。限 D+1 到 D+7', 'default' => ''],
        'DeliveryTime' => ['required' => 'Y', 'note' => '希望配達時間。01 13 時前／02 14-18 時／04 不指定', 'default' => ''],
        'IsFreight' => ['required' => 'Y', 'note' => '是否到付。Y／N。這個欄位不能修改，請帶原值', 'default' => 'N'],
        'ProductName' => ['required' => 'N', 'note' => '商品名稱。String(20)', 'default' => ''],
        'Memo' => ['required' => 'N', 'note' => '備註。String(100)', 'default' => ''],
        'RecipientZipCode' => ['required' => 'N', 'note' => '收件人郵碼。String(6)', 'default' => ''],
        'SenderZipCode' => ['required' => 'N', 'note' => '寄件人郵碼。String(6)', 'default' => ''],
    ];

    public function __construct(private Heimao $heimao)
    {
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    public function fields(): array
    {
        $fields = $this->heimao->credentialFields();
        $fields['OBTNumber'] = ['required' => 'Y', 'note' => '託運單號。String(12)。放在外層，不在 Order 裡'];
        $fields['Order'] = ['required' => 'Y', 'note' => '單筆訂單。以下 Order. 是這一筆的欄位'];
        foreach (self::ORDER_FIELDS as $name => $meta) {
            $fields['Order.'.$name] = ['required' => $meta['required'], 'note' => $meta['note']];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        $defaults = [];
        foreach (self::ORDER_FIELDS as $name => $meta) {
            $defaults[$name] = $meta['default'];
        }

        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'OBTNumber' => trim($this->OBTNumber),
            'Order' => $this->heimao->fill($defaults, $this->Order),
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

        $order = $body['Order'];
        $must = ['Thermosphere', 'Spec', 'RecipientName', 'RecipientAddress', 'SenderName', 'SenderAddress', 'TakeDate', 'DeliveryTime', 'IsFreight'];
        foreach ($must as $name) {
            if (trim((string) ($order[$name] ?? '')) === '') {
                return $this->heimao->result(false, 'Order.'.$name.' 為必填', ['payload' => $body]);
            }
        }
        if (trim((string) $order['RecipientTel']) === '' && trim((string) $order['RecipientMobile']) === '') {
            return $this->heimao->result(false, '收件人電話、手機擇一必填', ['payload' => $body]);
        }
        if (trim((string) $order['SenderTel']) === '' && trim((string) $order['SenderMobile']) === '') {
            return $this->heimao->result(false, '寄件人電話、手機擇一必填', ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '修改失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'payload' => $body,
        ]);
    }
}
