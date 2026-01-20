<?php

namespace App\Traits;

use Illuminate\Support\Carbon;

trait DateTimeTrait
{
    public function getDateTime($dateTime)
    {
        return Carbon::parse($dateTime)
            ->setTimezone(config('app.timezone'))
            ->format('Y-m-d H:i:s');
    }
}
