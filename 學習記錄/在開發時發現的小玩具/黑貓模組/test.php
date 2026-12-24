<?php

use App\Service\Heimao\Heimao;

/**
 * 控制器。前端打這支。
 * 這裡宣告要用黑貓的哪個功能，交給使用層組裝，確認後才送出。
 */
class Test extends Controller
{
    protected $heimao;

    protected $usage;

    function __construct(Heimao $heimao)
    {
        $this->heimao = $heimao;
        $this->usage = new Usage();
    }

    /**
     * 前端：請司機收貨。$orderId 是訂單編號。
     */
    public function call($orderId)
    {
        $packet = $this->usage->assemble($this->heimao->Call, $orderId);

        if (! $this->confirmed($packet)) {
            dd($packet);
        }

        dd($this->heimao->Call->send());
    }

    /**
     * 組好的資料不完整就停在這裡，不打黑貓。
     */
    private function confirmed(array $packet): bool
    {
        if (trim((string) ($packet['CustomerId'] ?? '')) === '' || trim((string) ($packet['CustomerToken'] ?? '')) === '') {
            return false;
        }
        if (trim((string) ($packet['ContactName'] ?? '')) === '' || trim((string) ($packet['ContactAddress'] ?? '')) === '') {
            return false;
        }

        return trim((string) ($packet['ContactTelNumber'] ?? '')) !== ''
            || trim((string) ($packet['ContactMobile'] ?? '')) !== '';
    }
}
