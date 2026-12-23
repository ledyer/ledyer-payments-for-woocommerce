<?php

declare(strict_types=1);

namespace Tests\Support;

class EndToEndTester extends \Codeception\Actor
{
    use _generated\EndToEndTesterActions;
    use Traits\CanSetUpStore;
    use Traits\CanDriveCheckout;
    use Traits\CanVerifyOrders;
}
