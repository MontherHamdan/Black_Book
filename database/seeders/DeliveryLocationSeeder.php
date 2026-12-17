<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class DeliveryLocationSeeder extends Seeder
{
    /** Bootstrap an empty directory without replacing live delivery IDs or activation settings. */
    public function run(): void
    {
        if (DB::table('governorates')->exists() || DB::table('cities')->exists() || DB::table('areas')->exists()) {
            return;
        }

        $sheet = IOFactory::load(storage_path('app/cities.xlsx'))->getActiveSheet();
        $rows = $sheet->toArray();
        if (array_shift($rows) !== ['Village Id', 'Village Name', 'Arabic Village Name', 'City Id', 'City Name', 'Region Id', 'Region Name']) {
            throw new RuntimeException('Unexpected location columns in cities.xlsx');
        }

        [$regions, $cities] = DB::transaction(function () use ($rows) {
            $regions = $cities = $areas = [];
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            foreach ($rows as $row) {
                if (! array_filter($row)) {
                    continue;
                }
                [$village, $name, $arabic, $city, $cityName, $region, $regionName] = array_map('trim', $row);
                if (! ctype_digit($village) || ! ctype_digit($city) || ! ctype_digit($region)
                    || ! $cityName || ! $regionName || ! ($name || $arabic)) {
                    throw new RuntimeException('Invalid location in cities.xlsx');
                }

                $regions[$region] ??= DB::table('governorates')->insertGetId($timestamps + [
                    'logestechs_id' => $region, 'name_ar' => $regionName, 'name_en' => $regionName,
                ]);
                $cities[$city] ??= DB::table('cities')->insertGetId($timestamps + [
                    'governorate_id' => $regions[$region],
                    'logestechs_id' => $city, 'name_ar' => $cityName, 'name_en' => $cityName,
                ]);
                $areas[$village] = $timestamps + [
                    'city_id' => $cities[$city], 'logestechs_id' => $village,
                    'name_ar' => $arabic ?: $name, 'name_en' => $name ?: $arabic,
                ];
            }
            foreach (array_chunk($areas, 100) as $batch) {
                DB::table('areas')->insert($batch);
            }

            return [$regions, $cities];
        });

        Cache::forget('location_governorates');
        foreach ($regions as $id) {
            Cache::forget("cities_{$id}");
        }
        foreach ($cities as $id) {
            Cache::forget("areas_{$id}");
        }
    }
}
