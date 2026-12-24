<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 列印託運單（快速到店）PrintOBTByB2S。
 * 沒有收件地址與希望配達日，改帶收件門市代碼。
 */
class PrintOBTByB2S
{
    public const SERVICE = 'PrintOBTByB2S';

    /** 列印類別。01：速達標準版型，由黑貓配號。 */
    public string $PrintType = '01';

    /** 01 A4 三模 B2S／02 熱轉印 B2S／03 A4 三模 B2S_QR／04 熱轉印 B2S_QR。 */
    public string $PrintOBTType = '01';

    /**
     * 訂單。每一筆是關聯陣列，最多 100 筆。
     *
     * @var list<array<string, mixed>>
     */
    public array $Orders = [];

    /** @var array<string, array{required:string,note:string,default:int|string}> */
    private const ORDER_FIELDS = [
        'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。String(12)。列印類別 01 時填空白', 'default' => ''],
        'OrderId' => ['required' => 'Y', 'note' => '訂單編號。String(35)。不可空白，也不可含 / _ @ | \\', 'default' => ''],
        'Thermosphere' => ['required' => 'Y', 'note' => '溫層。0001 常溫／0002 冷藏／0003 冷凍', 'default' => ''],
        'Spec' => ['required' => 'Y', 'note' => '規格。0001 60cm／0002 90cm／0003 120cm。沒有 150cm', 'default' => ''],
        'ReceiveStoreId' => ['required' => 'Y', 'note' => '收件門市代碼。String(50)', 'default' => ''],
        'RecipientName' => ['required' => 'Y', 'note' => '收件人姓名。String(30)。可含難字', 'default' => ''],
        'RecipientTel' => ['required' => 'Y', 'note' => '收件人電話。String(30)。允許空白', 'default' => ''],
        'RecipientMobile' => ['required' => 'Y', 'note' => '收件人手機。String(10)。須 09 開頭', 'default' => ''],
        'SenderName' => ['required' => 'Y', 'note' => '寄件人姓名。String(30)', 'default' => ''],
        'SenderTel' => ['required' => 'Y', 'note' => '寄件人電話。允許空白。與手機擇一', 'default' => ''],
        'SenderMobile' => ['required' => 'Y', 'note' => '寄件人手機。允許空白。與電話擇一', 'default' => ''],
        'SenderZipCode' => ['required' => 'Y', 'note' => '寄件人郵碼。String(6)，查郵號後取後 6 碼', 'default' => ''],
        'SenderAddress' => ['required' => 'Y', 'note' => '寄件人地址。String(120)', 'default' => ''],
        'IsCollection' => ['required' => 'Y', 'note' => '是否代收貨款。Y／N', 'default' => 'N'],
        'CollectionAmount' => ['required' => 'Y', 'note' => '代收金額。整數。代收為 N 填 0；為 Y 時 1 到 20000', 'default' => 0],
        'FBName' => ['required' => 'N', 'note' => 'FB 名稱。String(6)。中文、英文、數字', 'default' => ''],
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
        $fields['PrintType'] = ['required' => 'Y', 'note' => '列印類別。01：速達標準版型，由黑貓配號'];
        $fields['PrintOBTType'] = ['required' => 'Y', 'note' => '01 A4 三模 B2S（QR）／02 熱轉印 B2S（QR）／03 A4 三模 B2S_QR／04 熱轉印 B2S_QR'];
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
        $defaults = [];
        foreach (self::ORDER_FIELDS as $name => $meta) {
            $defaults[$name] = $meta['default'];
        }

        $rows = [];
        foreach ($this->Orders as $order) {
            if (is_array($order)) {
                $rows[] = $this->heimao->fill($defaults, $order);
            }
        }

        return [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'PrintType' => trim($this->PrintType) === '' ? '01' : trim($this->PrintType),
            'PrintOBTType' => trim($this->PrintOBTType) === '' ? '01' : trim($this->PrintOBTType),
            'Orders' => $rows,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if ($body['Orders'] === []) {
            return $this->heimao->result(false, 'Orders 為必填', ['payload' => $body]);
        }
        if (count($body['Orders']) > 100) {
            return $this->heimao->result(false, 'Orders 最多 100 筆', ['payload' => $body]);
        }

        $must = ['OrderId', 'Thermosphere', 'Spec', 'ReceiveStoreId', 'RecipientName', 'RecipientMobile', 'SenderName', 'SenderZipCode', 'SenderAddress', 'IsCollection'];
        foreach ($body['Orders'] as $index => $row) {
            $at = 'Orders 第 '.($index + 1).' 筆';
            foreach ($must as $name) {
                if (trim((string) ($row[$name] ?? '')) === '') {
                    return $this->heimao->result(false, $at.' '.$name.' 為必填', ['payload' => $body]);
                }
            }
            if (trim((string) $row['SenderTel']) === '' && trim((string) $row['SenderMobile']) === '') {
                return $this->heimao->result(false, $at.' 寄件人電話、手機擇一必填', ['payload' => $body]);
            }
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $orders = [];
        foreach ($resp['Data']['Orders'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $orders[] = [
                'obt_number' => (string) ($row['OBTNumber'] ?? ''),
                'order_id' => (string) ($row['OrderId'] ?? ''),
                'delivery_id' => (string) ($row['DeliveryId'] ?? ''),
            ];
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '列印失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'file_no' => (string) ($resp['Data']['FileNo'] ?? ''),
            'orders' => $orders,
            'payload' => $body,
        ]);
    }
}
