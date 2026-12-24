<?php

declare(strict_types=1);

namespace App\Service\Heimao;

/**
 * 下載託運單 DownloadOBT。
 * FileNo 須在列印成功後 24 小時內使用。
 */
class DownloadOBT
{
    public const SERVICE = 'DownloadOBT';

    /** 列印成功回傳的託運單下載檔案編號。 */
    public string $FileNo = '';

    /**
     * 只下載這些託運單號。空陣列表示該 FileNo 全部。
     * 送出時每一筆包成 OBTNumber。
     *
     * @var list<string>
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
        return array_merge($this->heimao->credentialFields(), [
            'FileNo' => ['required' => 'Y', 'note' => '託運單下載檔案編號。String(100)。列印成功後 24 小時內有效'],
            'Orders' => ['required' => 'N', 'note' => '要補印的託運單號。字串陣列。送出時每一筆包成 OBTNumber。不填則下載該 FileNo 全部'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function transmission(): array
    {
        $body = [
            'CustomerId' => trim($this->heimao->CustomerId),
            'CustomerToken' => trim($this->heimao->CustomerToken),
            'FileNo' => trim($this->FileNo),
        ];

        $orders = [];
        foreach ($this->Orders as $number) {
            $number = trim((string) $number);
            if ($number === '') {
                continue;
            }
            $orders[] = ['OBTNumber' => $number];
        }
        if ($orders !== []) {
            $body['Orders'] = $orders;
        }

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public function send(): array
    {
        $body = $this->transmission();
        if ($body['FileNo'] === '') {
            return $this->heimao->result(false, 'FileNo 為必填', ['payload' => $body]);
        }

        return $this->heimao->download(self::SERVICE, $body);
    }
}
