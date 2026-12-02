<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Providers' shop addresses, for services done at the shop. Everyone may see `area` (barangay and city) while the
 * provider offers shop visits; `address` and `addressLine` are only for the provider and for a client whose
 * request they accepted.
 */
class ProviderShops
{
    public function save(int $profileId, string $cityCode, string $barangayCode, string $addressLine): void
    {
        DB::table('provider_profiles')->where('id', $profileId)->update([
            'shop_city_code' => $cityCode, 'shop_barangay_code' => $barangayCode,
            'shop_address_line' => Crypt::encryptString(trim($addressLine)), 'updated_at' => now(),
        ]);
    }

    public function find(int $profileId): ?object
    {
        return $this->forProviders([$profileId])->get($profileId);
    }

    /**
     * @param  array<int, int>  $profileIds
     * @return Collection<int, object{region: string, province: string, city: string, barangay: string, addressLine: string, area: string, address: string}>
     */
    public function forProviders(array $profileIds): Collection
    {
        return DB::table('provider_profiles as p')->join('city_municipalities as city', 'city.code', '=', 'p.shop_city_code')
            ->join('regions as r', 'r.code', '=', 'city.region_code')->leftJoin('provinces as pr', 'pr.code', '=', 'city.province_code')
            ->join('barangays as b', 'b.code', '=', 'p.shop_barangay_code')
            ->whereIn('p.id', $profileIds)->whereNotNull('p.shop_address_line')
            ->get(['p.id', 'p.shop_address_line', 'r.name as region', 'pr.name as province', 'city.name as city', 'b.name as barangay'])
            ->mapWithKeys(function (object $shop): array {
                $line = Crypt::decryptString($shop->shop_address_line);

                return [(int) $shop->id => (object) [
                    'region' => $shop->region, 'province' => $shop->province ?? '', 'city' => $shop->city, 'barangay' => $shop->barangay, 'addressLine' => $line,
                    'area' => $shop->barangay.', '.$shop->city,
                    'address' => implode(', ', array_filter([$line, $shop->barangay, $shop->city, $shop->province])),
                ]];
            });
    }
}
