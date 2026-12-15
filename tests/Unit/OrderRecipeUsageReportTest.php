<?php

namespace Tests\Unit;

use App\Services\OrderRecipeUsageReport;
use PHPUnit\Framework\TestCase;

class OrderRecipeUsageReportTest extends TestCase
{
    public function test_lookup_name_mapping_is_case_insensitive_for_database_result_columns(): void
    {
        $service = new OrderRecipeUsageReport();
        $names = $service->lookupNames([
            (object) ['id' => 34, 'name' => 'Medium'],
            (object) ['ID' => 11, 'NAME' => 'Cheese Crust'],
        ]);

        $this->assertSame([34 => 'Medium', 11 => 'Cheese Crust'], $names);
    }

    public function test_mixed_recipe_sources_stay_separate_and_duplicate_addon_entries_are_summed(): void
    {
        $usage = (object) [
            'usage_id' => 6060,
            'order_id' => 70540,
            'order_detail_id' => 70521,
            'order_date' => '2026-12-13 00:00:00',
            'order_number' => 'ORD-70540',
            'branch_name' => 'Al-Musannah',
            'product_quantity_used' => 5,
        ];
        $sources = [[
            'type' => 'option', 'target_id' => 34, 'used_quantity' => 1,
        ], [
            'type' => 'addon', 'target_id' => 11, 'used_quantity' => 2,
        ], [
            'type' => 'addon', 'target_id' => 11, 'used_quantity' => 2,
        ]];

        $rows = (new OrderRecipeUsageReport())->buildRows(
            [$usage],
            ['6060' => $sources],
            [34 => 'Medium'],
            [11 => 'Cheese Crust']
        );

        $this->assertCount(2, $rows);
        $this->assertSame('Main Recipe', $rows[0]['source_label']);
        $this->assertSame('Medium', $rows[0]['source_name']);
        $this->assertSame(1.0, $rows[0]['quantity_used']);
        $this->assertSame('Add-on', $rows[1]['source_label']);
        $this->assertSame('Cheese Crust', $rows[1]['source_name']);
        $this->assertSame(4.0, $rows[1]['quantity_used']);
        $this->assertSame(5.0, array_sum(array_column($rows, 'quantity_used')));
    }

    public function test_negative_addon_usage_is_preserved_and_missing_source_falls_back_to_total(): void
    {
        $usage = (object) [
            'usage_id' => 6061,
            'order_id' => 70541,
            'order_detail_id' => 70522,
            'order_date' => '2026-12-13 00:00:00',
            'order_number' => 'ORD-70541',
            'branch_name' => 'Al-Musannah',
            'product_quantity_used' => -0.25,
        ];

        $rows = (new OrderRecipeUsageReport())->buildRows(
            [$usage],
            ['6061' => [['type' => 'addon', 'target_id' => 11, 'used_quantity' => -0.25]]],
            [],
            [11 => 'No Onion']
        );
        $this->assertCount(1, $rows);
        $this->assertSame(-0.25, $rows[0]['quantity_used']);

        $fallbackRows = (new OrderRecipeUsageReport())->buildRows([$usage], ['6061' => []]);
        $this->assertSame('Unresolved', $fallbackRows[0]['source_label']);
        $this->assertSame(-0.25, $fallbackRows[0]['quantity_used']);
    }
}
