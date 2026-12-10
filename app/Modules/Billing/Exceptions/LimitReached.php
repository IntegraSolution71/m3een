<?php

namespace App\Modules\Billing\Exceptions;

use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The academy's plan does not allow one more of something. Shown to the
 * person as a 403 with a message that points to the plan page.
 */
class LimitReached extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly ?int $limit)
    {
        parent::__construct(__('billing.limit_reached', [
            'what' => __('entitlement.'.$key),
            'limit' => $limit ?? '∞',
        ]));
    }

    public function toHttp(): HttpException
    {
        return new HttpException(403, $this->getMessage());
    }
}
