<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\OrderRecipeUsageController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class OrderRecipeAddOnParsingTest extends TestCase
{
    public function testFutureRecipeIsIdentifiedForSkippingWithoutTreatingUnconfiguredFoodAsFuture(): void
    {
        $futureRecipe = (object) ['recipe_date' => '2026-12-14'];
        $groups = collect([34 => collect([$futureRecipe])]);
        $selected = [
            34 => $this->invokeHelper('pickRecipeAsOf', [$groups, 34, \Illuminate\Support\Carbon::parse('2026-12-09')]),
            99 => null,
        ];
        $this->assertSame([34], $this->invokeHelper('notEffectiveRecipeIds', [$groups, $selected]));
    }

    public function testOlderEffectiveRecipeIsUsedWhenLatestRecipeIsInFuture(): void
    {
        $future = (object) ['id' => 8, 'recipe_date' => '2026-12-14'];
        $older = (object) ['id' => 7, 'recipe_date' => '2026-12-01'];
        $groups = collect([34 => collect([$future, $older])]);
        $selected = $this->invokeHelper('pickRecipeAsOf', [$groups, 34, \Illuminate\Support\Carbon::parse('2026-12-09')]);
        $this->assertSame($older, $selected);
        $this->assertSame([], $this->invokeHelper('notEffectiveRecipeIds', [$groups, [34 => $selected]]));
    }

    private function invokeHelper($name, array $arguments)
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, $name);
        $method->setAccessible(true);
        return $method->invokeArgs((new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor(), $arguments);
    }

    public function testConcretePosOptionResolvesToListAndKeepsAddonLineQuantity(): void
    {
        $variations = $this->invokeHelper('resolveVariationOptions', [[[
            'values' => [['option_id' => 72, 'label' => 'Medium']],
            'addons' => [['id' => 11, 'quantity' => 3, 'option_id' => 72]],
        ]], [72 => 34]]);
        $this->assertSame([34], $this->invokeHelper('extractOptionListIdsFromVariations', [$variations]));
        $this->assertSame([['id' => 11, 'quantity' => 3.0, 'option_ids' => [34]]], $this->addons($variations));
    }

    public function testUnknownConcreteOptionDoesNotGuessRecipeFromAnotherFood(): void
    {
        $variations = $this->invokeHelper('resolveVariationOptions', [[[
            'values' => [['option_id' => 999]],
            'addons' => [['id' => 11, 'quantity' => 1, 'option_id' => 999]],
        ]], [72 => 34]]);
        $this->assertSame([], $this->invokeHelper('extractOptionListIdsFromVariations', [$variations]));
        $this->assertSame([-1], $this->addons($variations)[0]['option_ids']);
    }

    public function testSavedListContextSurvivesCatalogueChanges(): void
    {
        $variations = $this->invokeHelper('resolveVariationOptions', [[[
            'values' => '[{"option_id":72,"options_list_id":34}]',
        ]], [72 => 99]]);
        $this->assertSame([34], $this->invokeHelper('extractOptionListIdsFromVariations', [$variations]));
    }

    public function testOnlyConfiguredOptionListsRequireRecipeProcessing(): void
    {
        $recipes = collect([34 => collect([(object) ['id' => 8]])]);
        $this->assertFalse($this->invokeHelper('hasConfiguredRecipe', [$recipes, [100, 101]]));
        $this->assertTrue($this->invokeHelper('hasConfiguredRecipe', [$recipes, [34]]));
        $this->assertTrue($this->invokeHelper('hasConfiguredRecipe', [$recipes, [34, 100]]));
    }

    public function testRecipeIsNotAppliedBeforeItsEffectiveDate(): void
    {
        $recipe = (object) ['recipe_date' => '2026-12-14'];
        $this->assertFalse($this->invokeHelper('recipeAppliesOnDate', [$recipe, \Illuminate\Support\Carbon::parse('2026-12-09')]));
        $this->assertTrue($this->invokeHelper('recipeAppliesOnDate', [$recipe, \Illuminate\Support\Carbon::parse('2026-12-14')]));
    }

    private function addons(array $variations, $topLevel = '[]'): array
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, 'extractAddOns');
        $method->setAccessible(true);
        $controller = (new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor();
        return $method->invoke($controller, $variations, $topLevel);
    }

    public function testSelectedAddonWithoutRecipeIsSkippedButConfiguredAddonResolves(): void
    {
        $recipe = (object) ['addonDtls' => collect([(object) ['addon_id' => 11]])];
        $selection = ['id' => 5, 'quantity' => 2.0, 'option_ids' => [34]];
        $this->assertSame(['status' => 'skip'], $this->invokeHelper('resolveAddOnRecipe', [[34 => $recipe], $selection]));
        $selection['id'] = 11;
        $this->assertSame(['status' => 'resolved', 'option_list_id' => 34],
            $this->invokeHelper('resolveAddOnRecipe', [[34 => $recipe], $selection]));
    }

    public function testUnconfiguredTopLevelAddonIsOptionalButAmbiguousConfiguredAddonIsRejected(): void
    {
        $recipe = (object) ['addonDtls' => collect([(object) ['addon_id' => 11]])];
        $selection = ['id' => 5, 'quantity' => 1.0, 'option_ids' => []];
        $this->assertSame(['status' => 'skip'],
            $this->invokeHelper('resolveAddOnRecipe', [[34 => $recipe, 35 => $recipe], $selection]));
        $selection['id'] = 11;
        $this->assertSame(['status' => 'error', 'reason' => 'ambiguous_addon_option'],
            $this->invokeHelper('resolveAddOnRecipe', [[34 => $recipe, 35 => $recipe], $selection]));
    }

    public function testUnresolvedAssociationIsNotSilentlySkippedAsUnconfigured(): void
    {
        $selection = ['id' => 11, 'quantity' => 1.0, 'option_ids' => [-1]];
        $this->assertSame(['status' => 'error', 'reason' => 'unresolved_addon_option'],
            $this->invokeHelper('resolveAddOnRecipe', [[], $selection]));
    }

    public function testRepeatedSameAddonPreservesBothPurchasedQuantitiesAndOptionContext(): void
    {
        $selections = $this->addons([['values' => [['option_id' => 72, 'options_list_id' => 34]],
            'addons' => [
                ['id' => 11, 'quantity' => 1, 'option_id' => 72],
                ['id' => 11, 'quantity' => 2, 'option_id' => 72],
            ]]]);
        $this->assertCount(2, $selections);
        $this->assertSame(3.0, array_sum(array_column($selections, 'quantity')));
        $this->assertSame([[34], [34]], array_column($selections, 'option_ids'));
    }

    public function testNestedAddOnQuantitiesAreTotalsAndRepeatedVariationsAreSummed(): void
    {
        $variations = [
            ['addons' => [['id' => 12, 'quantity' => 2]]],
            ['addons' => [['id' => 12, 'quantity' => 1], ['id' => 5, 'quantity' => 3]]],
        ];
        $this->assertSame([['id' => 12, 'quantity' => 2.0, 'option_ids' => [-1]], ['id' => 12, 'quantity' => 1.0, 'option_ids' => [-1]], ['id' => 5, 'quantity' => 3.0, 'option_ids' => [-1]]], $this->addons($variations));
    }

    public function testGeneralAndNestedSelectionsAreBothCounted(): void
    {
        $variations = [['addons' => [['id' => 12, 'quantity' => 2]]]];
        $topLevel = '[{"id":12,"quantity":2},{"id":7,"quantity":1}]';
        $this->assertSame([['id' => 12, 'quantity' => 2.0, 'option_ids' => [-1]], ['id' => 12, 'quantity' => 2.0, 'option_ids' => []], ['id' => 7, 'quantity' => 1.0, 'option_ids' => []]], $this->addons($variations, $topLevel));
    }

    public function testMissingAndNonPositiveQuantitiesAreIgnored(): void
    {
        $this->assertSame([], $this->addons([
            ['addons' => [['id' => 1], ['id' => 2, 'quantity' => 0], ['id' => 3, 'quantity' => -1]]],
        ]));
    }

    public function testOrderQuantityDoesNotAlterSavedAddOnQuantity(): void
    {
        // Live POS example: order quantity 5, add-on quantity 5, total price
        // equals five add-ons rather than twenty-five.
        $addons = $this->addons([['addons' => [['id' => 72, 'quantity' => 5]]]]);
        $this->assertSame(5.0, $addons[0]['quantity']);
    }

    public function testConcreteOptionAssociationAndUnknownAssociationArePreserved(): void
    {
        $selections = $this->addons([['values' => [
            ['option_id' => 501, 'options_list_id' => 71],
            ['option_id' => 502, 'options_list_id' => 72],
        ], 'addons' => [
            ['id' => 8, 'quantity' => 3, 'option_id' => 502],
            ['id' => 8, 'quantity' => 1, 'option_id' => 999],
        ]]]);
        $this->assertSame([72], $selections[0]['option_ids']);
        $this->assertSame([-1], $selections[1]['option_ids']);
    }

    public function testWaiterFallbackDoesNotGuessBetweenMultipleConfiguredOptions(): void
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, 'addonRecipeCandidates');
        $method->setAccessible(true);
        $controller = (new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor();
        $recipe = (object) ['addonDtls' => collect([(object) ['addon_id' => 8]])];
        $selection = ['id' => 8, 'quantity' => 3.0, 'option_ids' => []];
        $this->assertCount(2, $method->invoke($controller, [71 => $recipe, 72 => $recipe], $selection));
        $selection['option_ids'] = [72];
        $this->assertSame([72], array_keys($method->invoke($controller, [71 => $recipe, 72 => $recipe], $selection)));
        $selection['id'] = 99;
        $this->assertSame([], $method->invoke($controller, [72 => $recipe], $selection));
    }

    public function testMissingConcreteIdsDoNotOverwriteOtherSelectedOptions(): void
    {
        $selections = $this->addons([['values' => [
            ['options_list_id' => 71], ['options_list_id' => 72],
        ], 'addons' => [['id' => 8, 'quantity' => 2]]]]);
        $this->assertSame([71, 72], $selections[0]['option_ids']);
    }

    public function testEncodedValuesKeepConcreteOptionAssociation(): void
    {
        $selections = $this->addons([['values' => '[{"option_id":501,"options_list_id":71}]',
            'addons' => [['id' => 8, 'quantity' => 2, 'option_id' => 501]]]]);
        $this->assertSame([71], $selections[0]['option_ids']);
    }

    public function testNegativeOnlyIngredientRemainsNegative(): void
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, 'finalizeUsageRow');
        $method->setAccessible(true);
        $controller = (new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor();
        $row = $method->invoke($controller, ['order_quantity' => 2.0, 'product_quantity_used' => -0.06,
            'option_list_id' => null, 'food_recipe_id' => 10, '_sources' => [['type' => 'addon', 'used_quantity' => -0.06]]]);
        $this->assertSame(-0.06, $row['product_quantity_used']);
        $this->assertSame(-0.03, $row['product_quantity']);
    }

    public function testAggregateUsageKeepsEverySourceAndReconcilesPerItemQuantity(): void
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, 'finalizeUsageRow');
        $method->setAccessible(true);
        $controller = (new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor();
        $row = $method->invoke($controller, [
            'order_quantity' => 2.0,
            'product_quantity_used' => 0.3,
            'product_quantity' => 0.2,
            'option_list_id' => 43,
            'food_recipe_id' => 10,
            '_sources' => [
                'option:43:10' => ['type' => 'option', 'target_id' => 43, 'food_recipe_id' => 10, 'target_quantity' => 2.0, 'recipe_quantity' => 0.1, 'used_quantity' => 0.2],
                'addon:12:11' => ['type' => 'addon', 'target_id' => 12, 'food_recipe_id' => 11, 'target_quantity' => 1.0, 'recipe_quantity' => 0.1, 'used_quantity' => 0.1],
            ],
        ]);
        $this->assertNull($row['option_list_id']);
        $this->assertNull($row['food_recipe_id']);
        $this->assertSame(0.15, $row['product_quantity']);
        $this->assertCount(2, json_decode($row['source_breakdown'], true));
        $this->assertArrayNotHasKey('_sources', $row);
    }

    public function testAddOnOnlyUsageDoesNotClaimAnOptionListId(): void
    {
        $method = new ReflectionMethod(OrderRecipeUsageController::class, 'finalizeUsageRow');
        $method->setAccessible(true);
        $controller = (new ReflectionClass(OrderRecipeUsageController::class))->newInstanceWithoutConstructor();
        $row = $method->invoke($controller, [
            'order_quantity' => 5.0,
            'product_quantity_used' => 0.5,
            'product_quantity' => 0.1,
            'option_list_id' => null,
            'food_recipe_id' => 11,
            '_sources' => ['addon:72:11' => [
                'type' => 'addon', 'target_id' => 72, 'food_recipe_id' => 11,
                'target_quantity' => 5.0, 'recipe_quantity' => 0.1, 'used_quantity' => 0.5,
            ]],
        ]);
        $this->assertNull($row['option_list_id']);
        $this->assertSame(11, $row['food_recipe_id']);
        $this->assertSame(0.1, $row['product_quantity']);
    }
}
