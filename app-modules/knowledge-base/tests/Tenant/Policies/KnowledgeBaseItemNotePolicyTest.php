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

use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItemNote;
use App\Models\User;
use App\Settings\LicenseSettings;
use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    actingAs(User::factory()->create());
});

$abilities = [
    'view' => ['view', 'knowledge_base_item.*.view'],
    'update' => ['update', 'knowledge_base_item.*.update'],
    'delete' => ['delete', 'knowledge_base_item.*.update'],
];

it('is governed by the `knowledge_base_item` permissions of the parent article', function (string $ability, string $permission): void {
    $note = KnowledgeBaseItemNote::factory()->create();

    expect(Gate::forUser(User::factory()->create())->inspect($ability, $note)->denied())->toBeTrue()
        ->and(Gate::forUser(User::factory()->create()->givePermissionTo($permission))->inspect($ability, $note)->allowed())->toBeTrue();
})->with($abilities);

it('only allows creating notes for users with the `knowledge_base_item.*.update` permission', function (): void {
    $article = KnowledgeBaseItem::factory()->create();

    expect(Gate::forUser(User::factory()->create())->inspect('create', [KnowledgeBaseItemNote::class, $article])->denied())->toBeTrue()
        ->and(Gate::forUser(User::factory()->create()->givePermissionTo('knowledge_base_item.*.view'))->inspect('create', [KnowledgeBaseItemNote::class, $article])->denied())->toBeTrue()
        ->and(Gate::forUser(User::factory()->create()->givePermissionTo('knowledge_base_item.*.update'))->inspect('create', [KnowledgeBaseItemNote::class, $article])->allowed())->toBeTrue();
});

it('only allows bulk deleting notes for users with the `knowledge_base_item.*.update` permission', function (): void {
    expect(Gate::forUser(User::factory()->create())->inspect('deleteAny', KnowledgeBaseItemNote::class)->denied())->toBeTrue()
        ->and(Gate::forUser(User::factory()->create()->givePermissionTo('knowledge_base_item.*.update'))->inspect('deleteAny', KnowledgeBaseItemNote::class)->allowed())->toBeTrue();
});

it('is denied for every ability when the knowledge management add-on is disabled', function (string $ability, string $permission): void {
    $note = KnowledgeBaseItemNote::factory()->create();
    $user = User::factory()->create()->givePermissionTo($permission);

    expect(Gate::forUser($user)->inspect($ability, $note)->allowed())->toBeTrue();

    $settings = app(LicenseSettings::class);
    $settings->data->addons->knowledgeManagement = false;
    $settings->save();

    expect(Gate::forUser($user)->inspect($ability, $note)->denied())->toBeTrue();
})->with($abilities);
