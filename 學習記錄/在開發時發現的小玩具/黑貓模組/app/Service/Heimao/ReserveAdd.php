<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 逆物流新增 ReserveAdd。
 * 預約 D+1 取件，須在 D 日 16:30 前完成。取件日限 D+1 到 D+7。
 * Order 是單筆，不是陣列。
 */
class ReserveAdd
{
    public const SERVICE = 'ReserveAdd';

    /** 列印類別。01：速達協助列印，由黑貓配號。 */
    public string $PrintType = '01';

    /**
     * 單筆訂單。欄位見 fields() 的 Order. 開頭。
     *
     * @var array<string, mixed>
     */
    public array $Order = [];

    /** @var array<string, array{required:string,note:string,default:string}> */
    private const ORDER_FIELDS = [
        'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。String(12)。列印類別 01 時填空白', 'default' => ''],
        'OrderId' => ['required' => 'N', 'note' => '契約客戶訂單編號。String(35)，不可含空白', 'default' => ''],
        'Thermosphere' => ['required' => 'Y', 'note' => '溫層。0001 常溫／0002 冷藏／0003 冷凍', 'default' => ''],
        'Spec' => ['required' => 'Y', 'note' => '規格。0001 60cm／0002 90cm／0003 120cm／0004 150cm', 'default' => ''],
        'RecipientName' => ['required' => 'Y', 'note' => '收件人姓名。String(30)', 'default' => ''],
        'RecipientTel' => ['required' => 'Y', 'note' => '收件人電話。String(30)，允許空白。與手機擇一', 'default' => ''],
        'RecipientMobile' => ['required' => 'Y', 'note' => '收件人手機。String(10)，允許空白。與電話擇一', 'default' => ''],
        'RecipientAddress' => ['required' => 'Y', 'note' => '收件人地址。String(120)。速達前往配送的地址', 'default' => ''],
        'SenderName' => ['required' => 'Y', 'note' => '寄件人姓名。String(30)', 'default' => ''],
        'SenderTel' => ['required' => 'Y', 'note' => '寄件人電話。String(30)，允許空白。與手機擇一', 'default' => ''],
        'SenderMobile' => ['required' => 'Y', 'note' => '寄件人手機。String(10)，允許空白。與電話擇一', 'default' => ''],
        'SenderAddress' => ['required' => 'Y', 'note' => '寄件人地址。String(120)。速達前往集貨的地址', 'default' => ''],
        'TakeDate' => ['required' => 'Y', 'note' => '取件日期。yyyyMMdd。限 D+1 到 D+7。休假日不服務', 'default' => ''],
        'DeliveryTime' => ['required' => 'Y', 'note' => '希望配達時間。01 13 時前／02 14-18 時／04 不指定', 'default' => ''],
        'IsFreight' => ['required' => 'Y', 'note' => '是否到付。Y／N', 'default' => 'N'],
        'ProductName' => ['required' => 'N', 'note' => '商品名稱。String(20)', 'default' => ''],
        'Memo' => ['required' => 'N', 'note' => '備註。String(100)', 'default' => ''],
        'RecipientZipCode' => ['required' => 'N', 'note' => '收件人郵碼。String(6)。建議先查郵號取後 6 碼', 'default' => ''],
        'SenderZipCode' => ['required' => 'N', 'note' => '寄件人郵碼。String(6)。建議先查郵號取後 6 碼', 'default' => ''],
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
        $fields['PrintType'] = ['required' => 'Y', 'note' => '列印類別。01：速達協助列印，由黑貓配號'];
        $fields['Order'] = ['required' => 'Y', 'note' => '單筆訂單，不是陣列。以下 Order. 是這一筆的欄位'];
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
            'PrintType' => trim($this->PrintType) === '' ? '01' : trim($this->PrintType),
            'Order' => $this->heimao->fill($defaults, $this->Order),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        $error = $this->problem($body['Order']);
        if ($error !== null) {
            return $this->heimao->result(false, $error, ['payload' => $body]);
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';
        $order = is_array($resp['Data']['Order'] ?? null) ? $resp['Data']['Order'] : [];

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '新增失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'obt_number' => (string) ($order['OBTNumber'] ?? ''),
            'order_id' => (string) ($order['OrderId'] ?? ''),
            'payload' => $body,
        ]);
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function problem(array $order): ?string
    {
        $must = ['Thermosphere', 'Spec', 'RecipientName', 'RecipientAddress', 'SenderName', 'SenderAddress', 'TakeDate', 'DeliveryTime', 'IsFreight'];
        foreach ($must as $name) {
            if (trim((string) ($order[$name] ?? '')) === '') {
                return 'Order.'.$name.' 為必填';
            }
        }
        if (trim((string) $order['RecipientTel']) === '' && trim((string) $order['RecipientMobile']) === '') {
            return '收件人電話、手機擇一必填';
        }
        if (trim((string) $order['SenderTel']) === '' && trim((string) $order['SenderMobile']) === '') {
            return '寄件人電話、手機擇一必填';
        }

        return null;
    }
}
