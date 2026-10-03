<?php

namespace App\Services;

use App\Models\CashBoxClosing;
use App\Repositories\CashBoxClosingRepository;
use App\Repositories\CashBoxRepository;
use App\Traits\ApiResponseTrait;
use Illuminate\Support\Carbon;

class CashBoxService
{
    use ApiResponseTrait;

    private CashBoxRepository $cashBoxRepository;
    private CashBoxClosingRepository $closingRepository;

    public function __construct(
        CashBoxRepository $cashBoxRepository,
        CashBoxClosingRepository $closingRepository
    ) {
        $this->cashBoxRepository = $cashBoxRepository;
        $this->closingRepository = $closingRepository;
    }

    public function getCashBox(array $inputs)
    {
        // بلا مدى صريح: من آخر إغلاق حتى الآن (§1.2 من مواصفات 1.9)، فيبدأ
        // الصندوق من صفر بعد كل إغلاق. وإن لم يُغلق بعد فمن بداية اليوم —
        // السلوك السابق كما هو. المدى الصريح لا تمسّه الإغلاقات.
        $created_at_from = isset($inputs['created_at_from'])
            ? Carbon::parse($inputs['created_at_from'])->format('Y-m-d H:i:s')
            : ($this->closingRepository->lastClosedAt()?->format('Y-m-d H:i:s')
                ?? Carbon::now()->startOfDay()->format('Y-m-d H:i:s'));

        $created_at_to = isset($inputs['created_at_to'])
            ? $this->endOfPeriod($inputs['created_at_to'])
            : Carbon::now()->format('Y-m-d H:i:s');

        // التراكم يبدأ من آخر إغلاق دائماً — حتى مع مدى عرضٍ صريح: الرصيد
        // مالٌ في الصندوق، والإغلاق أفرغه. أما حركات الفترة المعروضة فمداها
        // ما طلبه المستخدم.
        $data = $this->cashBoxRepository->getCashBoxData(
            $created_at_from,
            $created_at_to,
            $this->closingRepository->lastClosedAt()?->format('Y-m-d H:i:s')
        );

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

    /* ------------------------------ الإغلاقات ------------------------------ */

    public function listClosings()
    {
        return $this->sendResponse(
            $this->closingRepository->all(),
            'تم الحصول على إغلاقات الصندوق'
        );
    }

    /**
     * يسجّل إغلاقاً بالرصيد الحالي. لا يُحذف ولا يُعدَّل أي سجل حركة —
     * الإغلاق نقطة بداية جديدة فقط.
     */
    public function close(array $inputs)
    {
        $now = Carbon::now();
        $lastClosedAt = $this->closingRepository->lastClosedAt()?->format('Y-m-d H:i:s');
        // أول إغلاق لا سابق له، فالمُغلَق كل ما في الصندوق منذ البداية —
        // لا صافي اليوم، وإلا ضاع مال الأمس من الرقم المُسجَّل.
        $from = $lastClosedAt ?? '1970-01-01 00:00:00';

        $data = $this->cashBoxRepository->getCashBoxData(
            $from,
            $now->format('Y-m-d H:i:s'),
            $lastClosedAt
        );

        $closing = $this->closingRepository->create(
            $inputs['name'],
            $now,
            (float) $data['balance'],
            $inputs['note'] ?? null
        );

        return $this->sendResponse(
            ['id' => $closing->id, 'balance' => $closing->balance],
            'تم إغلاق الصندوق'
        );
    }

    /**
     * بيانات فترة إغلاق سابق: من الإغلاق الذي قبله حتى لحظة هذا الإغلاق.
     *
     * أول إغلاق لا سابق له، فتبدأ فترته من أبعد نقطة ممكنة — أي كل ما سبقه.
     */
    public function showClosing(CashBoxClosing $closing)
    {
        $from = $this->closingRepository->previousClosedAt($closing)
            ?->format('Y-m-d H:i:s')
            ?? '1970-01-01 00:00:00';

        $data = $this->cashBoxRepository->getCashBoxData(
            $from,
            $closing->closed_at->format('Y-m-d H:i:s'),
            $from
        );

        $data['closing'] = $closing;

        return $this->sendResponse($data, 'تم الحصول على بيانات الفترة');
    }
}
