<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class MerchandisingPromotionResolver
{
    /**
     * Return the lowest eligible campaign price for a product on an order date.
     * A fixed promotional price is treated as the final unit price; otherwise
     * the campaign percentage is calculated from the effective customer price.
     *
     * @return array{campaign_id:int,campaign_code:string,price:float}|null
     */
    public function bestForProduct(
        int $companyId,
        ?int $branchId,
        int $productId,
        string $orderDate,
        float $listPrice
    ): ?array {
        if ($listPrice <= 0) {
            return null;
        }

        $campaigns = DB::table('merchandising_campaign_items as items')
            ->join('merchandising_campaigns as campaigns', 'campaigns.id', '=', 'items.campaign_id')
            ->where('items.company_id', $companyId)
            ->where('campaigns.company_id', $companyId)
            ->where('items.product_id', $productId)
            ->where('campaigns.status', 'active')
            ->whereDate('campaigns.starts_on', '<=', $orderDate)
            ->whereDate('campaigns.ends_on', '>=', $orderDate)
            ->where(function ($query) use ($branchId) {
                $query->whereNull('campaigns.branch_id');
                if ($branchId !== null) {
                    $query->orWhere('campaigns.branch_id', $branchId);
                }
            })
            ->select([
                'campaigns.id as campaign_id',
                'campaigns.campaign_code',
                'campaigns.discount_percent',
                'items.promotional_price',
            ])
            ->get();

        $best = null;
        foreach ($campaigns as $campaign) {
            $price = $campaign->promotional_price !== null
                ? round((float) $campaign->promotional_price, 2)
                : round($listPrice * (1 - ((float) $campaign->discount_percent / 100)), 2);

            if ($price < 0 || $price >= $listPrice - 0.005) {
                continue;
            }
            if ($best === null || $price < $best['price'] - 0.005) {
                $best = [
                    'campaign_id' => (int) $campaign->campaign_id,
                    'campaign_code' => (string) $campaign->campaign_code,
                    'price' => $price,
                ];
            }
        }

        return $best;
    }
}
