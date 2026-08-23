<?php

namespace App\Services;

use App\Repositories\CashBoxRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Carbon;

class CashBoxService
{
    use ApiResponseTrait;

    private CashBoxRepository $cashBoxRepository;

    public function __construct(CashBoxRepository $cashBoxRepository)
    {
        $this->cashBoxRepository = $cashBoxRepository;
    }

    public function getCashBox(array $inputs)
    {
        // الافتراضي: من بداية اليوم حتى الآن
        $created_at_from = isset($inputs['created_at_from'])
            ? Carbon::parse($inputs['created_at_from'])->format('Y-m-d H:i:s')
            : Carbon::now()->startOfDay()->format('Y-m-d H:i:s');

        $created_at_to = isset($inputs['created_at_to'])
            ? $this->endOfPeriod($inputs['created_at_to'])
            : Carbon::now()->format('Y-m-d H:i:s');

        $data = $this->cashBoxRepository->getCashBoxData($created_at_from, $created_at_to);

        return $this->sendResponse(
            $data,
            'تم الحصول على بيانات الصندوق'
        );
    }

    /**
     * تاريخ نهاية الفترة: إذا وصل بلا وقت (منتصف الليل) يُعتبر نهاية اليوم
     * حتى لا تُستبعد حركات اليوم المختار عند اختيار فترة من منتقي التواريخ.
     */
    private function endOfPeriod(string $dateTime): string
    {
        $date = Carbon::parse($dateTime);
        if ($date->format('H:i:s') === '00:00:00') {
            $date = $date->endOfDay();
        }
        return $date->format('Y-m-d H:i:s');
    }
}
