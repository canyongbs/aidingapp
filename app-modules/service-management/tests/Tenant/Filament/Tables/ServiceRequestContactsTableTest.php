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
use AidingApp\Contact\Models\Organization;
use AidingApp\ServiceManagement\Filament\Tables\ServiceRequestContactsTable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TableSelect\Livewire\TableSelectLivewireComponent;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

it('excludes archived contacts', function (): void {
    asSuperAdmin();

    $contact = Contact::factory()->create();
    $archivedContact = Contact::factory()->archived()->create();

    Livewire::test(TableSelectLivewireComponent::class, [
        'tableConfiguration' => base64_encode(ServiceRequestContactsTable::class),
    ])
        ->assertCanSeeTableRecords([$contact])
        ->assertCanNotSeeTableRecords([$archivedContact]);
});

it('does not offer archived organizations in the organization filter', function (): void {
    asSuperAdmin();

    $organization = Organization::factory()->create();
    $archivedOrganization = Organization::factory()->archived()->create();

    $tableSelectLivewireComponent = Livewire::test(TableSelectLivewireComponent::class, [
        'tableConfiguration' => base64_encode(ServiceRequestContactsTable::class),
    ])->instance();
    assert($tableSelectLivewireComponent instanceof TableSelectLivewireComponent);

    $select = $tableSelectLivewireComponent
        ->getTableFiltersForm()
        ->getComponentByStatePath('organization_id.value');

    assert($select instanceof Select);

    $options = $select->getOptions();

    expect($options)
        ->toHaveKey($organization->getKey())
        ->not()->toHaveKey($archivedOrganization->getKey());
});
