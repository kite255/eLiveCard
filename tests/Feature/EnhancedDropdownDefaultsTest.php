<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use Filament\Forms\Components\Select;
use Filament\Tables\Filters\SelectFilter;
use Tests\TestCase;

class EnhancedDropdownDefaultsTest extends TestCase
{
    public function test_form_selects_and_table_filters_use_enhanced_dropdowns_by_default(): void
    {
        $options = ContributionCampaign::statuses();
        $field = Select::make('status')->options($options)->required()->default(ContributionCampaign::STATUS_DRAFT);
        $filter = SelectFilter::make('status')->options($options);

        $this->assertFalse($field->isNative());
        $this->assertFalse($filter->isNative());
        $this->assertSame(['draft', 'active', 'paused', 'completed', 'archived'], array_keys($field->getOptions()));
        $this->assertSame($options, $filter->getOptions());
        $this->assertTrue($field->isRequired());
    }

    public function test_native_opt_out_and_searchable_multi_select_behaviour_remain_available(): void
    {
        $this->assertTrue(Select::make('native_example')->native(true)->isNative());
        $this->assertTrue(SelectFilter::make('native_filter')->native(true)->isNative());
        $field = Select::make('related')->multiple()->searchable();
        $this->assertTrue($field->isMultiple());
        $this->assertTrue($field->isSearchable());
    }
}
