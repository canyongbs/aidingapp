<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

use AidingApp\Contact\Models\Contact;
use AidingApp\Department\Models\Department;
use AidingApp\Group\Models\Group;
use AidingApp\Report\Enums\ReportAccessKey;
use AidingApp\Report\Filament\Pages\ServiceRequests;
use AidingApp\Report\Filament\Widgets\ServiceRequestCategoryDistributionDonutChart;
use AidingApp\Report\Filament\Widgets\ServiceRequestsOverTimeBarChart;
use AidingApp\Report\Filament\Widgets\ServiceRequestsStats;
use AidingApp\Report\Filament\Widgets\ServiceRequestsTable;
use AidingApp\Report\Filament\Widgets\ServiceRequestStatusDistributionDonutChart;
use AidingApp\Report\Filament\Widgets\ServiceRequestTypesTable;
use AidingApp\Report\Models\ReportDepartmentAccess;
use AidingApp\Report\Models\ReportUserAccess;
use AidingApp\ServiceManagement\Enums\ServiceRequestCategory;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\ServiceManagement\Models\ServiceRequestTypeCategory;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

/**
 * Enable the Service Management addon and grant the given user access to the
 * Service Requests report so the page can be mounted in tests.
 */
$grantServiceRequestsReportAccess = function (User $user): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();
    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::ServiceRequests->value,
        'user_id' => $user->getKey(),
    ]);
};

it('is gated with proper access control', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = false;
    $settings->save();

    $user = User::factory()->create(['timezone' => 'UTC']);

    actingAs($user);

    Livewire::test(ServiceRequests::class)->assertForbidden();

    $settings->data->addons->serviceManagement = true;
    $settings->save();

    Livewire::test(ServiceRequests::class)->assertForbidden();

    ReportUserAccess::factory()->create([
        'report_key' => ReportAccessKey::ServiceRequests->value,
        'user_id' => $user->getKey(),
    ]);

    Livewire::test(ServiceRequests::class)->assertOk();
});

it('grants access to a user belonging to a department that has been granted access', function (): void {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->serviceManagement = true;
    $settings->save();

    $department = Department::factory()->create();

    $user = User::factory()->create(['timezone' => 'UTC', 'department_id' => $department->getKey()]);

    actingAs($user);

    Livewire::test(ServiceRequests::class)->assertForbidden();

    ReportDepartmentAccess::factory()->create([
        'report_key' => ReportAccessKey::ServiceRequests->value,
        'department_id' => $department->getKey(),
    ]);

    Livewire::test(ServiceRequests::class)->assertOk();
});

it('renders the service request types filter and quick-load controls', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    Livewire::test(ServiceRequests::class)
        ->assertOk()
        ->assertFormFieldExists('serviceRequestTypes', form: 'filtersForm')
        ->assertActionVisible(TestAction::make('loadAffiliatedServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', schema: 'filtersForm'))
        ->assertActionVisible(TestAction::make('clearServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', schema: 'filtersForm'));
});

it('groups the type options by the service catalog hierarchy', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $parentCategory = ServiceRequestTypeCategory::factory()->create(['parent_id' => null, 'name' => 'Parent Category']);
    $childCategory = ServiceRequestTypeCategory::factory()->create(['parent_id' => $parentCategory->getKey(), 'name' => 'Child Category']);

    $categorisedType = ServiceRequestType::factory()->create(['name' => 'Nested Type']);
    $childCategory->types()->attach($categorisedType->getKey(), ['sort' => 1]);

    $uncategorisedType = ServiceRequestType::factory()->create(['name' => 'Loner Type']);

    $tree = ListServiceRequests::buildTypeTreeOptions();

    // Find the uncategorized type in the tree
    $uncategorizedNode = collect($tree)->first(fn (array $node): bool => $node['value'] === $uncategorisedType->getKey());
    expect($uncategorizedNode)
        ->toBeArray()
        ->toHaveKey('value', $uncategorisedType->getKey())
        ->toHaveKey('name', 'Loner Type');

    // Find the parent category and verify it has the child category with the type
    $parentNode = collect($tree)->first(fn (array $node): bool => $node['value'] === 'category_' . $parentCategory->getKey());
    expect($parentNode)->toBeArray();

    $childNode = collect($parentNode['children'] ?? [])->first(fn (array $node): bool => $node['value'] === 'category_' . $childCategory->getKey());
    expect($childNode)->toBeArray();

    $children = $childNode['children'] ?? [];

    assert(is_array($children));

    $typeNode = collect($children)->first(fn (array $node): bool => $node['value'] === $categorisedType->getKey());
    expect($typeNode)
        ->toBeArray()
        ->toHaveKey('value', $categorisedType->getKey())
        ->toHaveKey('name', 'Nested Type');
});

it('orders grouped type options by category sort and pivot sort', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $laterRoot = ServiceRequestTypeCategory::factory()->create(['parent_id' => null, 'name' => 'Later Root', 'sort' => 20]);
    $earlierRoot = ServiceRequestTypeCategory::factory()->create(['parent_id' => null, 'name' => 'Earlier Root', 'sort' => 10]);
    $earlierChild = ServiceRequestTypeCategory::factory()->create(['parent_id' => $earlierRoot->getKey(), 'name' => 'Earlier Child', 'sort' => 5]);

    $earlierRootSecondType = ServiceRequestType::factory()->create(['name' => 'Second In Root']);
    $earlierRoot->types()->attach($earlierRootSecondType->getKey(), ['sort' => 20]);

    $earlierRootFirstType = ServiceRequestType::factory()->create(['name' => 'First In Root']);
    $earlierRoot->types()->attach($earlierRootFirstType->getKey(), ['sort' => 10]);

    $childType = ServiceRequestType::factory()->create(['name' => 'Child Type']);
    $earlierChild->types()->attach($childType->getKey(), ['sort' => 5]);

    $laterRootType = ServiceRequestType::factory()->create(['name' => 'Later Root Type']);
    $laterRoot->types()->attach($laterRootType->getKey(), ['sort' => 1]);

    $tree = ListServiceRequests::buildTypeTreeOptions();

    $rootCategoryOrder = collect($tree)
        ->filter(fn (array $node): bool => str_starts_with($node['value'], 'category_'))
        ->map(fn (array $node): string => $node['name'])
        ->values()
        ->all();

    expect($rootCategoryOrder)->toBe(['Earlier Root', 'Later Root']);

    $earlierRootNode = collect($tree)->first(fn (array $node): bool => $node['value'] === 'category_' . $earlierRoot->getKey());

    $childNode = collect($earlierRootNode['children'])->first(fn (array $node): bool => $node['value'] === 'category_' . $earlierChild->getKey());
    expect($childNode)->toBeArray();

    $typeIds = collect($earlierRootNode['children'])
        ->reject(fn (array $node): bool => str_starts_with($node['value'], 'category_'))
        ->map(fn (array $node): string => $node['value'])
        ->values()
        ->all();

    expect($typeIds)->toBe([
        $earlierRootFirstType->getKey(),
        $earlierRootSecondType->getKey(),
    ]);
});

it('orders types within a category by pivot sort rather than the global sort', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $category = ServiceRequestTypeCategory::factory()->create(['parent_id' => null, 'name' => 'Area', 'sort' => 1]);

    $globalFirst = ServiceRequestType::factory()->create(['name' => 'Global First', 'sort' => 1]);
    $globalSecond = ServiceRequestType::factory()->create(['name' => 'Global Second', 'sort' => 2]);

    $category->types()->attach($globalFirst->getKey(), ['sort' => 20]);
    $category->types()->attach($globalSecond->getKey(), ['sort' => 10]);

    $tree = ListServiceRequests::buildTypeTreeOptions();

    $areaNode = collect($tree)->first(fn (array $node): bool => $node['value'] === 'category_' . $category->getKey());

    $typeNames = collect($areaNode['children'])
        ->reject(fn (array $node): bool => str_starts_with($node['value'], 'category_'))
        ->map(fn (array $node): string => $node['name'])
        ->values()
        ->all();

    expect($typeNames)->toBe(['Global Second', 'Global First']);
});

it('excludes archived types from the filter options', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $activeType = ServiceRequestType::factory()->create(['name' => 'Active Type']);

    $archivedType = ServiceRequestType::factory()->create(['name' => 'Archived Type']);
    $archivedType->archive();

    $deletedType = ServiceRequestType::factory()->create(['name' => 'Deleted Type']);
    $deletedType->delete();

    $tree = ListServiceRequests::buildTypeTreeOptions(withoutArchived: true);

    // Flatten the tree to get all type IDs
    $flattenedIds = collect($tree)
        ->map(fn (array $node): array => [$node['value'], ...collect($node['children'])->map(fn (array $child): string => $child['value'])->values()->all()])
        ->flatten()
        ->filter(fn (string $value): bool => ! str_starts_with($value, 'category_'))
        ->values()
        ->all();

    expect($flattenedIds)
        ->toContain($activeType->getKey())
        ->not()->toContain($archivedType->getKey())
        ->not()->toContain($deletedType->getKey());
});

it('keeps archived types available to the service requests list filter', function (): void {
    $activeType = ServiceRequestType::factory()->create(['name' => 'Active Type']);

    $archivedType = ServiceRequestType::factory()->create(['name' => 'Archived Type']);
    $archivedType->archive();

    $flattenedIds = collect(ListServiceRequests::buildTypeTreeOptions())
        ->map(fn (array $node): array => [$node['value'], ...collect($node['children'])->map(fn (array $child): string => $child['value'])->values()->all()])
        ->flatten()
        ->reject(fn (string $value): bool => str_starts_with($value, 'category_'))
        ->values()
        ->all();

    expect($flattenedIds)
        ->toContain($activeType->getKey())
        ->toContain($archivedType->getKey());
});

it('resolves every type the user manages or audits as an affiliated type', function () use ($grantServiceRequestsReportAccess): void {
    $department = Department::factory()->create();

    $user = User::factory()->create(['timezone' => 'UTC', 'department_id' => $department->getKey()]);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $managerUserType = ServiceRequestType::factory()->create();
    $managerUserType->managerUsers()->attach($user);

    $auditorUserType = ServiceRequestType::factory()->create();
    $auditorUserType->auditorUsers()->attach($user);

    $managerDepartmentType = ServiceRequestType::factory()->create();
    $managerDepartmentType->managerDepartments()->attach($department);

    $auditorDepartmentType = ServiceRequestType::factory()->create();
    $auditorDepartmentType->auditorDepartments()->attach($department);

    $managerGroup = Group::factory()->create();
    $managerGroup->users()->attach($user);
    $managerGroupType = ServiceRequestType::factory()->create();
    $managerGroupType->managerGroups()->attach($managerGroup);

    $auditorGroup = Group::factory()->create();
    $auditorGroup->users()->attach($user);
    $auditorGroupType = ServiceRequestType::factory()->create();
    $auditorGroupType->auditorGroups()->attach($auditorGroup);

    $archivedUserAffiliatedType = ServiceRequestType::factory()->create();
    $archivedUserAffiliatedType->managerUsers()->attach($user);
    $archivedUserAffiliatedType->archive();

    $archivedDepartmentAffiliatedType = ServiceRequestType::factory()->create();
    $archivedDepartmentAffiliatedType->managerDepartments()->attach($department);
    $archivedDepartmentAffiliatedType->archive();

    $deletedAffiliatedType = ServiceRequestType::factory()->create();
    $deletedAffiliatedType->managerUsers()->attach($user);
    $deletedAffiliatedType->delete();

    $unaffiliatedType = ServiceRequestType::factory()->create();

    $serviceRequests = Livewire::test(ServiceRequests::class)->instance();
    assert($serviceRequests instanceof ServiceRequests);

    $ids = $serviceRequests->getAffiliatedServiceRequestTypeIds();

    expect($ids)
        ->toEqualCanonicalizing([
            $managerUserType->getKey(),
            $auditorUserType->getKey(),
            $managerDepartmentType->getKey(),
            $auditorDepartmentType->getKey(),
            $managerGroupType->getKey(),
            $auditorGroupType->getKey(),
        ])
        ->not()->toContain($archivedUserAffiliatedType->getKey())
        ->not()->toContain($archivedDepartmentAffiliatedType->getKey())
        ->not()->toContain($deletedAffiliatedType->getKey())
        ->not()->toContain($unaffiliatedType->getKey());
});

it('populates the filter with affiliated types via the My Affiliated Types action', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $affiliatedType = ServiceRequestType::factory()->create();
    $affiliatedType->managerUsers()->attach($user);

    $archivedAffiliatedType = ServiceRequestType::factory()->create();
    $archivedAffiliatedType->managerUsers()->attach($user);
    $archivedAffiliatedType->archive();

    ServiceRequestType::factory()->create();

    Livewire::test(ServiceRequests::class)
        ->callAction(TestAction::make('loadAffiliatedServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->assertSet('filters.serviceRequestTypes', [$affiliatedType->getKey()]);
});

it('warns instead of changing the filter when the user has no affiliated types', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $type = ServiceRequestType::factory()->create();

    Livewire::test(ServiceRequests::class)
        ->set('filters.serviceRequestTypes', [$type->getKey()])
        ->callAction(TestAction::make('loadAffiliatedServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->assertNotified('You are not a manager or auditor of any Service Request Types')
        ->assertSet('filters.serviceRequestTypes', [$type->getKey()]);
});

it('keeps the types selected by the My Affiliated Types action when the page is revisited', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $affiliatedType = ServiceRequestType::factory()->create();
    $affiliatedType->managerUsers()->attach($user);

    Livewire::test(ServiceRequests::class)
        ->callAction(TestAction::make('loadAffiliatedServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->assertSet('filters.serviceRequestTypes', [$affiliatedType->getKey()]);

    Livewire::test(ServiceRequests::class)
        ->assertSet('filters.serviceRequestTypes', [$affiliatedType->getKey()]);
});

it('keeps the filter empty when the page is revisited after the Clear action', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $type = ServiceRequestType::factory()->create();

    Livewire::test(ServiceRequests::class)
        ->set('filters.serviceRequestTypes', [$type->getKey()])
        ->callAction(TestAction::make('clearServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->assertSet('filters.serviceRequestTypes', []);

    Livewire::test(ServiceRequests::class)
        ->assertSet('filters.serviceRequestTypes', []);
});

it('disables clear action until at least one type is selected', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $type = ServiceRequestType::factory()->create();

    Livewire::test(ServiceRequests::class)
        ->assertActionDisabled(TestAction::make('clearServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->set('filters.serviceRequestTypes', [$type->getKey()])
        ->assertActionEnabled(TestAction::make('clearServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'));
});

it('clears the selected types via the Clear action', function () use ($grantServiceRequestsReportAccess): void {
    $user = User::factory()->create(['timezone' => 'UTC']);

    $grantServiceRequestsReportAccess($user);

    actingAs($user);

    $type = ServiceRequestType::factory()->create();

    Livewire::test(ServiceRequests::class)
        ->set('filters.serviceRequestTypes', [$type->getKey()])
        ->callAction(TestAction::make('clearServiceRequestTypes')->schemaComponent('serviceRequestTypeActions', 'filtersForm'))
        ->assertSet('filters.serviceRequestTypes', []);
});

it('filters the service requests table by the selected types', function (): void {
    $typeA = ServiceRequestType::factory()->create(['name' => 'Type A']);
    $typeB = ServiceRequestType::factory()->create(['name' => 'Type B']);

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->getKey()])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->getKey()])->create();

    $status = ServiceRequestStatus::factory()->state([
        'classification' => SystemServiceRequestClassification::Open,
    ])->create();

    $requestA = ServiceRequest::factory()->state([
        'priority_id' => $priorityA->getKey(),
        'status_id' => $status->getKey(),
        'respondent_id' => Contact::factory(),
    ])->create();

    $requestB = ServiceRequest::factory()->state([
        'priority_id' => $priorityB->getKey(),
        'status_id' => $status->getKey(),
        'respondent_id' => Contact::factory(),
    ])->create();

    Livewire::test(ServiceRequestsTable::class, [
        'cacheTag' => 'test-service-requests-table-type-filter',
        'pageFilters' => ['serviceRequestTypes' => [$typeA->getKey()]],
    ])
        ->assertCanSeeTableRecords(collect([$requestA]))
        ->assertCanNotSeeTableRecords(collect([$requestB]));

    Livewire::test(ServiceRequestsTable::class, [
        'cacheTag' => 'test-service-requests-table-type-filter-all',
        'pageFilters' => [],
    ])
        ->assertCanSeeTableRecords(collect([$requestA, $requestB]));
});

it('filters the request types table by the selected types', function (): void {
    $typeA = ServiceRequestType::factory()->create(['name' => 'Type A']);
    $typeB = ServiceRequestType::factory()->create(['name' => 'Type B']);

    Livewire::test(ServiceRequestTypesTable::class, [
        'cacheTag' => 'test-service-request-types-table-type-filter',
        'pageFilters' => ['serviceRequestTypes' => [$typeA->getKey()]],
    ])
        ->assertCanSeeTableRecords(collect([$typeA]))
        ->assertCanNotSeeTableRecords(collect([$typeB]));
});

it('respects the selected types in the service requests stats', function (): void {
    $typeA = ServiceRequestType::factory()->create();
    $typeB = ServiceRequestType::factory()->create();

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->getKey()])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->getKey()])->create();

    $status = ServiceRequestStatus::factory()->state([
        'classification' => SystemServiceRequestClassification::Open,
    ])->create();

    ServiceRequest::factory()->count(2)->state([
        'priority_id' => $priorityA->getKey(),
        'status_id' => $status->getKey(),
    ])->create();

    ServiceRequest::factory()->count(3)->state([
        'priority_id' => $priorityB->getKey(),
        'status_id' => $status->getKey(),
    ])->create();

    $widget = new ServiceRequestsStats();
    $widget->cacheTag = 'test-service-requests-stats-type-filter';
    $widget->pageFilters = ['serviceRequestTypes' => [$typeA->getKey()]];

    $stats = $widget->getStats();

    expect($stats[0]->getValue())->toEqual('2');
});

it('respects the selected types in the status distribution chart', function (): void {
    $typeA = ServiceRequestType::factory()->create();
    $typeB = ServiceRequestType::factory()->create();

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->getKey()])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->getKey()])->create();

    $status = ServiceRequestStatus::factory()->state([
        'name' => 'Open',
        'classification' => SystemServiceRequestClassification::Open,
    ])->create();

    ServiceRequest::factory()->count(2)->state([
        'priority_id' => $priorityA->getKey(),
        'status_id' => $status->getKey(),
    ])->create();

    ServiceRequest::factory()->count(3)->state([
        'priority_id' => $priorityB->getKey(),
        'status_id' => $status->getKey(),
    ])->create();

    $widget = new ServiceRequestStatusDistributionDonutChart();
    $widget->cacheTag = 'test-service-request-status-type-filter';
    $widget->pageFilters = ['serviceRequestTypes' => [$typeA->getKey()]];

    $data = $widget->getData();

    expect(array_sum($data['datasets'][0]['data']->all()))->toBe(2);
});

it('respects the selected types in the category distribution chart', function (): void {
    $typeA = ServiceRequestType::factory()->create();
    $typeB = ServiceRequestType::factory()->create();

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->getKey()])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->getKey()])->create();

    $status = ServiceRequestStatus::factory()->state([
        'classification' => SystemServiceRequestClassification::Open,
    ])->create();

    ServiceRequest::factory()->count(2)->state([
        'priority_id' => $priorityA->getKey(),
        'status_id' => $status->getKey(),
        'category' => ServiceRequestCategory::Incident,
    ])->create();

    ServiceRequest::factory()->count(3)->state([
        'priority_id' => $priorityB->getKey(),
        'status_id' => $status->getKey(),
        'category' => ServiceRequestCategory::Request,
    ])->create();

    $widget = new ServiceRequestCategoryDistributionDonutChart();
    $widget->cacheTag = 'test-service-request-category-type-filter';
    $widget->pageFilters = ['serviceRequestTypes' => [$typeA->getKey()]];

    $data = $widget->getData();

    expect($data['labels']->all())->toBe([(string) ServiceRequestCategory::Incident->getLabel()])
        ->and(array_sum($data['datasets'][0]['data']->all()))->toBe(2);
});

it('respects the selected types in the requests over time chart', function (): void {
    $typeA = ServiceRequestType::factory()->create();
    $typeB = ServiceRequestType::factory()->create();

    $priorityA = ServiceRequestPriority::factory()->state(['type_id' => $typeA->getKey()])->create();
    $priorityB = ServiceRequestPriority::factory()->state(['type_id' => $typeB->getKey()])->create();

    $status = ServiceRequestStatus::factory()->state([
        'classification' => SystemServiceRequestClassification::Open,
    ])->create();

    ServiceRequest::factory()->count(2)->state([
        'priority_id' => $priorityA->getKey(),
        'status_id' => $status->getKey(),
        'created_at' => now()->subMonth(),
    ])->create();

    ServiceRequest::factory()->count(3)->state([
        'priority_id' => $priorityB->getKey(),
        'status_id' => $status->getKey(),
        'created_at' => now()->subMonth(),
    ])->create();

    $widget = new ServiceRequestsOverTimeBarChart();
    $widget->cacheTag = 'test-service-requests-over-time-type-filter';
    $widget->pageFilters = ['serviceRequestTypes' => [$typeA->getKey()]];

    $data = $widget->getData();

    expect(array_sum($data['datasets'][0]['data']))->toBe(2);
});
