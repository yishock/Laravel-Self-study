<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 列印託運單（宅配）PrintOBT。
 *
 * 使用層：
 *   $heimao->PrintOBT->Orders = [[ 'OrderId' => 'SN001', ... ]];
 *   $heimao->PrintOBT->fields();
 *   $heimao->PrintOBT->transmission();
 */
class PrintOBT
{
    public const SERVICE = 'PrintOBT';

    /** 列印類別。01：速達標準版型，由黑貓配號。 */
    public string $PrintType = '01';

    /** 01 A4 二模宅配／02 A4 三模宅配／03 熱轉印宅配。 */
    public string $PrintOBTType = '01';

    /**
     * 訂單。每一筆是關聯陣列，最多 100 筆。欄位見 fields() 的 Orders. 開頭。
     *
     * @var list<array<string, mixed>>
     */
    public array $Orders = [];

    /** @var array<string, array{required:string,note:string,default:int|string}> */
    private const ORDER_FIELDS = [
        'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。String(12)。列印類別 01 時填空白，由黑貓配號', 'default' => ''],
        'OrderId' => ['required' => 'Y', 'note' => '契約客戶訂單編號。String(35)，不可含空白', 'default' => ''],
        'Thermosphere' => ['required' => 'Y', 'note' => '溫層。0001 常溫／0002 冷藏／0003 冷凍', 'default' => ''],
        'Spec' => ['required' => 'Y', 'note' => '規格。0001 60cm／0002 90cm／0003 120cm／0004 150cm', 'default' => ''],
        'ReceiptLocation' => ['required' => 'Y', 'note' => '收付地點。01 到宅／02 到所', 'default' => '01'],
        'ReceiptStationNo' => ['required' => 'N', 'note' => '收付處編號。String(20)。收付地點 02 才填，此時收件地址填空白', 'default' => ''],
        'RecipientName' => ['required' => 'Y', 'note' => '收件人姓名。String(30)', 'default' => ''],
        'RecipientTel' => ['required' => 'Y', 'note' => '收件人電話。String(30)，允許空白。與手機擇一必填', 'default' => ''],
        'RecipientMobile' => ['required' => 'Y', 'note' => '收件人手機。String(10)，允許空白，有值須 09 開頭。與電話擇一必填', 'default' => ''],
        'RecipientAddress' => ['required' => 'Y', 'note' => '收件人地址。String(120)。到所時填空白', 'default' => ''],
        'SenderName' => ['required' => 'Y', 'note' => '寄件人姓名。String(30)', 'default' => ''],
        'SenderTel' => ['required' => 'Y', 'note' => '寄件人電話。String(30)，允許空白。與手機擇一必填', 'default' => ''],
        'SenderMobile' => ['required' => 'Y', 'note' => '寄件人手機。String(10)，允許空白。與電話擇一必填', 'default' => ''],
        'SenderZipCode' => ['required' => 'Y', 'note' => '寄件人郵碼。String(6)，查郵號後取後 6 碼', 'default' => ''],
        'SenderAddress' => ['required' => 'Y', 'note' => '寄件人地址。String(120)', 'default' => ''],
        'ShipmentDate' => ['required' => 'Y', 'note' => '出貨日期。yyyyMMdd。國定假日、周日不配送', 'default' => ''],
        'DeliveryDate' => ['required' => 'Y', 'note' => '希望配達日期。yyyyMMdd。須大於出貨日，且不可超過出貨日 7 天', 'default' => ''],
        'DeliveryTime' => ['required' => 'Y', 'note' => '希望配達時間。01 13 時前／02 14-18 時／04 不指定', 'default' => ''],
        'IsFreight' => ['required' => 'Y', 'note' => '是否到付。Y／N。為 Y 時不可代收', 'default' => 'N'],
        'IsCollection' => ['required' => 'Y', 'note' => '是否代收貨款。Y／N。為 Y 時不可到付', 'default' => 'N'],
        'CollectionAmount' => ['required' => 'Y', 'note' => '代收金額。整數。代收為 N 時填 0；為 Y 時 1 到 100000', 'default' => 0],
        'IsSwipe' => ['required' => 'Y', 'note' => '是否允許刷卡。Y／N', 'default' => 'N'],
        'IsMobilePay' => ['required' => 'N', 'note' => '是否允許手機支付。Y／N', 'default' => 'N'],
        'IsDeclare' => ['required' => 'Y', 'note' => '是否報值。Y／N。代收 2 萬以下不提供報值', 'default' => 'N'],
        'DeclareAmount' => ['required' => 'Y', 'note' => '報值金額。整數。不報值填 0；報值為 20001 到 100000', 'default' => 0],
        'ProductTypeId' => ['required' => 'Y', 'note' => '商品類別。0001 一般食品到 0015 其他', 'default' => ''],
        'ProductName' => ['required' => 'Y', 'note' => '商品名稱。String(20)。不可含文件、發票、帳單等字', 'default' => ''],
        'Memo' => ['required' => 'N', 'note' => '備註。String(100)', 'default' => ''],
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
        $fields['PrintType'] = ['required' => 'Y', 'note' => '列印類別。String(2)。01：速達標準版型，由黑貓配號'];
        $fields['PrintOBTType'] = ['required' => 'Y', 'note' => '列印託運單類別。01 A4 二模宅配／02 A4 三模宅配／03 熱轉印宅配'];
        $fields['Orders'] = ['required' => 'Y', 'note' => '訂單資料。最多 100 筆。以下 Orders. 是每一筆的欄位'];
        foreach (self::ORDER_FIELDS as $name => $meta) {
            $fields['Orders.'.$name] = ['required' => $meta['required'], 'note' => $meta['note']];
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'PrintType' => trim($this->PrintType) === '' ? '01' : trim($this->PrintType),
            'PrintOBTType' => trim($this->PrintOBTType) === '' ? '01' : trim($this->PrintOBTType),
            'Orders' => $this->rows(),
        ];
    }

    /**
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

        $numbers = [];
        foreach ($resp['Data']['Orders'] ?? [] as $row) {
            if (is_array($row) && isset($row['OBTNumber'])) {
                $numbers[] = (string) $row['OBTNumber'];
            }
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '列印失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'file_no' => (string) ($resp['Data']['FileNo'] ?? ''),
            'obt_numbers' => $numbers,
            'payload' => $body,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        $defaults = [];
        foreach (self::ORDER_FIELDS as $name => $meta) {
            $defaults[$name] = $meta['default'];
        }

        $rows = [];
        foreach ($this->Orders as $order) {
            if (! is_array($order)) {
                continue;
            }
            $rows[] = $this->heimao->fill($defaults, $order);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function problem(array $body): ?string
    {
        if ($body['Orders'] === []) {
            return 'Orders 為必填';
        }
        if (count($body['Orders']) > 100) {
            return 'Orders 最多 100 筆';
        }

        $must = ['OrderId', 'Thermosphere', 'Spec', 'ReceiptLocation', 'RecipientName', 'RecipientAddress', 'SenderName', 'SenderZipCode', 'SenderAddress', 'ShipmentDate', 'DeliveryDate', 'DeliveryTime', 'IsFreight', 'IsCollection', 'IsSwipe', 'IsDeclare', 'ProductTypeId', 'ProductName'];
        foreach ($body['Orders'] as $index => $row) {
            $at = 'Orders 第 '.($index + 1).' 筆';
            foreach ($must as $name) {
                if (trim((string) ($row[$name] ?? '')) === '') {
                    return $at.' '.$name.' 為必填';
                }
            }
            if (trim((string) $row['RecipientTel']) === '' && trim((string) $row['RecipientMobile']) === '') {
                return $at.' 收件人電話、手機擇一必填';
            }
            if (trim((string) $row['SenderTel']) === '' && trim((string) $row['SenderMobile']) === '') {
                return $at.' 寄件人電話、手機擇一必填';
            }
        }

        return null;
    }
}
