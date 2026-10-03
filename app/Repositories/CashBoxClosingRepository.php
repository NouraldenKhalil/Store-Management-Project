<?php

namespace App\Repositories;

use App\Models\CashBoxClosing;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class CashBoxClosingRepository
{
    /** الإغلاقات، الأحدث أولاً. */
    public function all(): Collection
    {
        return CashBoxClosing::query()->orderByDesc('closed_at')->get();
    }

    public function create(string $name, Carbon $closedAt, float $balance, ?string $note): CashBoxClosing
    {
        return CashBoxClosing::create([
            'name' => $name,
            'closed_at' => $closedAt,
            'balance' => $balance,
            'note' => $note,
            'store_id' => Tenant::id(),
        ]);
    }

    /** لحظة آخر إغلاق، أو null إن لم يُغلق الصندوق بعد. */
    public function lastClosedAt(): ?Carbon
    {
        $closing = CashBoxClosing::query()->orderByDesc('closed_at')->first();

        return $closing?->closed_at;
    }

    /**
     * بداية الفترة التي يغطّيها [$closing]: لحظة الإغلاق الذي قبله.
     *
     * null يعني «من البداية» — هذا أول إغلاق، ففترته كل ما سبقه.
     */
    public function previousClosedAt(CashBoxClosing $closing): ?Carbon
    {
        $previous = CashBoxClosing::query()
            ->where('closed_at', '<', $closing->closed_at)
            ->orderByDesc('closed_at')
            ->first();

        return $previous?->closed_at;
    }
}
