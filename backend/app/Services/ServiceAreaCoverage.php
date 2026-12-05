<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which towns a provider's service area covers. An area names one city (optionally one barangay), or no city at
 * all: then it covers every city in its province, or in its region when the region has no provinces (NCR).
 * Queries pass the areas table as `a`.
 */
class ServiceAreaCoverage
{
    /** Keeps only the areas (alias `a`) that cover the given city. */
    public function whereCovers(Builder $areas, string $cityCode): Builder
    {
        $city = DB::table('city_municipalities')->where('code', $cityCode)->first(['region_code', 'province_code']);

        return $areas->where(fn (Builder $covers) => $covers->where('a.city_municipality_code', $cityCode)
            ->when($city, fn (Builder $query) => $query->orWhere(fn (Builder $wide) => $wide->whereNull('a.city_municipality_code')
                ->where('a.region_code', $city->region_code)
                ->when($city->province_code, fn (Builder $in) => $in->where('a.province_code', $city->province_code), fn (Builder $in) => $in->whereNull('a.province_code')))));
    }

    /**
     * What people see for one area: "Barangay IX, Tanjay City", "Tanjay City" or "All of Negros Oriental".
     * The row needs `city` and `barangay` names, plus `province` and `region` names for areas without a city.
     */
    public function label(object $area): string
    {
        if ($area->city === null) {
            return 'All of '.($area->province ?? $area->region);
        }

        return $area->barangay ? $area->barangay.', '.$area->city : $area->city;
    }
}
