<?php

use AidingApp\Authorization\Models\Permission;

$expectedApiPermissions = [
    'advisories.view-any',
    'advisories.create',
    'advisories.*.view',
    'advisories.*.update',
    'advisories.*.delete',
    'contacts.view-any',
    'contacts.create',
    'contacts.*.view',
    'contacts.*.update',
    'contacts.*.delete',
    'organization.view-any',
    'organization.create',
    'organization.*.view',
    'organization.*.update',
    'organization.*.delete',
    'service_request.view-any',
    'service_request.*.view',
    'service_request.*.update',
    'settings.view-any',
    'settings.create',
    'settings.*.view',
    'settings.*.update',
    'settings.*.delete',
    'user.view-any',
    'user.create',
    'user.*.view',
    'user.*.update',
    'user.*.delete',
];

it('contains only API permissions used by registered authenticated endpoints', function () use ($expectedApiPermissions): void {
    $actualApiPermissions = Permission::query()
        ->where('guard_name', 'api')
        ->pluck('name')
        ->all();

    sort($expectedApiPermissions);
    sort($actualApiPermissions);

    expect($actualApiPermissions)->toBe($expectedApiPermissions);
});