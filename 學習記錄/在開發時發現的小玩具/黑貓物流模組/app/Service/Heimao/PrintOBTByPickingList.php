<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 列印託運單（撿貨明細）PrintOBTByPickingList。
 * 訂單沒有頂層 OrderId，訂單編號在 Detail.Body。
 * PrintOBTType 和宅配不同：01 是 A4 三模撿貨單，02 是 A4 二模撿貨單。
 */
class PrintOBTByPickingList
{
    public const SERVICE = 'PrintOBTByPickingList';

    /** 列印類別。01：速達標準版型，由黑貓配號。 */
    public string $PrintType = '01';

    /** 01 A4 三模撿貨單／02 A4 二模撿貨單。 */
    public string $PrintOBTType = '01';

    /**
     * 訂單。每一筆可再帶 Detail（標題、明細、頁尾）。
     *
     * @var list<array<string, mixed>>
     */
    public array $Orders = [];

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
        $fields['PrintOBTType'] = ['required' => 'Y', 'note' => '01 A4 三模撿貨單／02 A4 二模撿貨單。代碼和宅配不一樣'];
        $fields['Orders'] = ['required' => 'Y', 'note' => '訂單資料。最多 100 筆'];
        foreach ($this->orderNotes() as $name => $meta) {
            $fields['Orders.'.$name] = $meta;
        }
        foreach ($this->detailNotes() as $name => $meta) {
            $fields['Orders.Detail.'.$name] = $meta;
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        $rows = [];
        foreach ($this->Orders as $order) {
            if (! is_array($order)) {
                continue;
            }
            $detail = is_array($order['Detail'] ?? null) ? $order['Detail'] : [];
            unset($order['Detail']);
            $row = $this->heimao->fill($this->orderDefaults(), $order);
            $row['Detail'] = $this->detail($detail);
            $rows[] = $row;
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

        $must = ['Thermosphere', 'Spec', 'ReceiptLocation', 'RecipientName', 'RecipientAddress', 'SenderName', 'SenderZipCode', 'SenderAddress', 'ShipmentDate', 'DeliveryDate', 'DeliveryTime', 'IsFreight', 'IsCollection', 'IsSwipe', 'IsDeclare'];
        foreach ($body['Orders'] as $index => $row) {
            $at = 'Orders 第 '.($index + 1).' 筆';
            foreach ($must as $name) {
                if (trim((string) ($row[$name] ?? '')) === '') {
                    return $this->heimao->result(false, $at.' '.$name.' 為必填', ['payload' => $body]);
                }
            }
            if (trim((string) $row['RecipientTel']) === '' && trim((string) $row['RecipientMobile']) === '') {
                return $this->heimao->result(false, $at.' 收件人電話、手機擇一必填', ['payload' => $body]);
            }
            if (trim((string) $row['SenderTel']) === '' && trim((string) $row['SenderMobile']) === '') {
                return $this->heimao->result(false, $at.' 寄件人電話、手機擇一必填', ['payload' => $body]);
            }
            foreach ($row['Detail']['Body'] as $line => $item) {
                if (trim((string) ($item['OrderId'] ?? '')) === '') {
                    return $at.' 明細第 '.($line + 1).' 筆 OrderId 為必填';
                }
            }
        }

        $resp = $this->heimao->call(self::SERVICE, $body);
        if (isset($resp['ok']) && $resp['ok'] === false) {
            return $resp;
        }

        $ok = ($resp['IsOK'] ?? 'N') === 'Y';

        return $this->heimao->result($ok, (string) ($resp['Message'] ?? ($ok ? 'OK' : '列印失敗')), [
            'srv_tran_id' => (string) ($resp['SrvTranId'] ?? ''),
            'file_no' => (string) ($resp['Data']['FileNo'] ?? ''),
            'orders' => is_array($resp['Data']['Orders'] ?? null) ? $resp['Data']['Orders'] : [],
            'payload' => $body,
        ]);
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    private function orderNotes(): array
    {
        return [
            'OBTNumber' => ['required' => 'Y', 'note' => '託運單號。列印類別 01 時填空白'],
            'Thermosphere' => ['required' => 'Y', 'note' => '溫層。0001 常溫／0002 冷藏／0003 冷凍'],
            'Spec' => ['required' => 'Y', 'note' => '規格。0001 60cm／0002 90cm／0003 120cm／0004 150cm'],
            'ReceiptLocation' => ['required' => 'Y', 'note' => '收付地點。01 到宅／02 到所'],
            'ReceiptStationNo' => ['required' => 'N', 'note' => '收付處編號。到所才填'],
            'RecipientName' => ['required' => 'Y', 'note' => '收件人姓名。String(30)'],
            'RecipientTel' => ['required' => 'Y', 'note' => '收件人電話。允許空白。與手機擇一'],
            'RecipientMobile' => ['required' => 'Y', 'note' => '收件人手機。允許空白。與電話擇一'],
            'RecipientAddress' => ['required' => 'Y', 'note' => '收件人地址。String(120)'],
            'SenderName' => ['required' => 'Y', 'note' => '寄件人姓名。String(30)'],
            'SenderTel' => ['required' => 'Y', 'note' => '寄件人電話。允許空白。與手機擇一'],
            'SenderMobile' => ['required' => 'Y', 'note' => '寄件人手機。允許空白。與電話擇一'],
            'SenderZipCode' => ['required' => 'Y', 'note' => '寄件人郵碼。String(6)'],
            'SenderAddress' => ['required' => 'Y', 'note' => '寄件人地址。String(120)'],
            'ShipmentDate' => ['required' => 'Y', 'note' => '出貨日期。yyyyMMdd'],
            'DeliveryDate' => ['required' => 'Y', 'note' => '希望配達日期。yyyyMMdd。須大於出貨日，不可超過 7 天'],
            'DeliveryTime' => ['required' => 'Y', 'note' => '希望配達時間。01／02／04'],
            'IsFreight' => ['required' => 'Y', 'note' => '是否到付。Y／N'],
            'IsCollection' => ['required' => 'Y', 'note' => '是否代收。Y／N'],
            'CollectionAmount' => ['required' => 'Y', 'note' => '代收金額。代收為 N 填 0；為 Y 時 1 到 100000'],
            'IsSwipe' => ['required' => 'Y', 'note' => '是否允許刷卡。Y／N'],
            'IsMobilePay' => ['required' => 'N', 'note' => '是否允許手機支付。Y／N'],
            'IsDeclare' => ['required' => 'Y', 'note' => '是否報值。Y／N'],
            'DeclareAmount' => ['required' => 'Y', 'note' => '報值金額。不報值填 0'],
            'ProductTypeId' => ['required' => 'N', 'note' => '商品類別。0001 到 0015。可不填，明細裡再填'],
            'ProductName' => ['required' => 'N', 'note' => '商品名稱。String(20)。可不填'],
            'Memo' => ['required' => 'N', 'note' => '備註。String(100)'],
        ];
    }

    /**
     * @return array<string, array{required:string,note:string}>
     */
    private function detailNotes(): array
    {
        return [
            'Title.Column01' => ['required' => 'Y', 'note' => '自訂欄位 1 標題。String(5)。不需要就填空白'],
            'Title.Column02' => ['required' => 'Y', 'note' => '自訂欄位 2 標題。String(5)'],
            'Title.Column03' => ['required' => 'Y', 'note' => '自訂欄位 3 標題。String(5)'],
            'Title.Column04' => ['required' => 'Y', 'note' => '自訂欄位 4 標題。String(5)'],
            'Body' => ['required' => 'Y', 'note' => '明細。至少一筆'],
            'Body.OrderId' => ['required' => 'Y', 'note' => '契約客戶訂單編號。String(35)，不可含空白'],
            'Body.ProductTypeId' => ['required' => 'Y', 'note' => '商品類別。0001 到 0015'],
            'Body.ProductName' => ['required' => 'Y', 'note' => '商品名稱。String(32)。超過會被黑貓截斷'],
            'Body.Quantity' => ['required' => 'Y', 'note' => '數量。1 到 99'],
            'Body.Price' => ['required' => 'Y', 'note' => '單價。0 到 999999'],
            'Body.Amount' => ['required' => 'Y', 'note' => '合計。數量乘單價。0 到 99999999'],
            'Body.Column01' => ['required' => 'Y', 'note' => '自訂欄位 1 內容。String(20)。不需要就填空白'],
            'Body.Column02' => ['required' => 'Y', 'note' => '自訂欄位 2 內容。String(20)'],
            'Body.Column03' => ['required' => 'Y', 'note' => '自訂欄位 3 內容。String(20)'],
            'Body.Column04' => ['required' => 'Y', 'note' => '自訂欄位 4 內容。String(20)'],
            'TotalQuantity' => ['required' => 'N', 'note' => '加總數量。1 到 9999'],
            'TotalAmount' => ['required' => 'N', 'note' => '加總合計。0 到 9999999999'],
            'Footer.Row01' => ['required' => 'Y', 'note' => '頁尾第 1 行。String(50)。不需要就填空白'],
            'Footer.Row02' => ['required' => 'Y', 'note' => '頁尾第 2 行。String(50)'],
            'Footer.Row03' => ['required' => 'Y', 'note' => '頁尾第 3 行。String(50)'],
            'Footer.Row04' => ['required' => 'Y', 'note' => '頁尾第 4 行。String(50)'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderDefaults(): array
    {
        return [
            'OBTNumber' => '',
            'Thermosphere' => '',
            'Spec' => '',
            'ReceiptLocation' => '01',
            'ReceiptStationNo' => '',
            'RecipientName' => '',
            'RecipientTel' => '',
            'RecipientMobile' => '',
            'RecipientAddress' => '',
            'SenderName' => '',
            'SenderTel' => '',
            'SenderMobile' => '',
            'SenderZipCode' => '',
            'SenderAddress' => '',
            'ShipmentDate' => '',
            'DeliveryDate' => '',
            'DeliveryTime' => '',
            'IsFreight' => 'N',
            'IsCollection' => 'N',
            'CollectionAmount' => 0,
            'IsSwipe' => 'N',
            'IsMobilePay' => 'N',
            'IsDeclare' => 'N',
            'DeclareAmount' => 0,
            'ProductTypeId' => '',
            'ProductName' => '',
            'Memo' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array<string, mixed>
     */
    private function detail(array $detail): array
    {
        $title = $this->heimao->fill(
            ['Column01' => '', 'Column02' => '', 'Column03' => '', 'Column04' => ''],
            is_array($detail['Title'] ?? null) ? $detail['Title'] : []
        );

        $body = [];
        $given = is_array($detail['Body'] ?? null) ? $detail['Body'] : [];
        if ($given === []) {
            $given = [[]];
        }
        foreach ($given as $item) {
            if (! is_array($item)) {
                continue;
            }
            $body[] = $this->heimao->fill([
                'OrderId' => '',
                'ProductTypeId' => '',
                'ProductName' => '',
                'Quantity' => 1,
                'Price' => 0,
                'Amount' => 0,
                'Column01' => '',
                'Column02' => '',
                'Column03' => '',
                'Column04' => '',
            ], $item);
        }

        $footer = $this->heimao->fill(
            ['Row01' => '', 'Row02' => '', 'Row03' => '', 'Row04' => ''],
            is_array($detail['Footer'] ?? null) ? $detail['Footer'] : []
        );

        return [
            'Title' => $title,
            'Body' => $body,
            'TotalQuantity' => (int) ($detail['TotalQuantity'] ?? 0),
            'TotalAmount' => (int) ($detail['TotalAmount'] ?? 0),
            'Footer' => $footer,
        ];
    }
}
