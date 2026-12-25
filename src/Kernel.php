<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // The app is used in Morocco: every date and time rule (for example
        // "the start time must not be in the past") uses this timezone,
        // whatever the php.ini of the machine says.
        date_default_timezone_set('Africa/Casablanca');

        parent::boot();
    }
}