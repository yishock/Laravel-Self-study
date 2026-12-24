<?php

use App\Service\Heimao\Call;

/**
 * 使用層。不決定要叫哪一支 API，也不送出。
 * 控制器把黑貓功能與訂單編號（或已取出的資料）交進來，這裡組裝後回傳。
 */
class Usage
{

    /**
     * 組裝這支 API 的傳輸資料。$source 是訂單編號，或已經取出的訂單資料。
     */
    public function assemble(object $api, $source): array
    {
        $order = is_array($source) ? $source : $this->order($source);

        if ($api instanceof Call) {
            $api->CustomerName = (string) ($order['customer_name'] ?? '');
            $api->ContactName = (string) ($order['contact_name'] ?? '');
            $api->ContactGender = (string) ($order['contact_gender'] ?? '');
            $api->ContactTelArea = (string) ($order['contact_tel_area'] ?? '');
            $api->ContactTelNumber = (string) ($order['contact_tel_number'] ?? '');
            $api->ContactTelExt = (string) ($order['contact_tel_ext'] ?? '');
            $api->ContactMobile = (string) ($order['contact_mobile'] ?? '');
            $api->ContactAddress = (string) ($order['contact_address'] ?? '');
            $api->NormalQuantity = (int) ($order['normal_quantity'] ?? 0);
            $api->ColdQuantity = (int) ($order['cold_quantity'] ?? 0);
            $api->FreezeQuantity = (int) ($order['freeze_quantity'] ?? 0);
            $api->IsContact = (string) ($order['is_contact'] ?? 'N');
            $api->IsTrolley = (string) ($order['is_trolley'] ?? 'N');
            $api->Memo = (string) ($order['memo'] ?? '');
        }

        return $api->transmission();
    }

    /**
     * 用訂單編號拿訂單。這裡改成自己的查詢。
     */
    private function order($orderId): array
    {
        return [
            'id' => $orderId,
            'customer_name' => 'XXXX',
            'contact_name' => '王小明',
            'contact_gender' => '01',
            'contact_tel_area' => '02',
            'contact_tel_number' => '87121298',
            'contact_tel_ext' => '',
            'contact_mobile' => '0912345678',
            'contact_address' => '台北市南京東路三段261號',
            'normal_quantity' => 1,
            'cold_quantity' => 1,
            'freeze_quantity' => 0,
            'is_contact' => 'Y',
            'is_trolley' => 'N',
            'memo' => '測試',
        ];
    }
}
