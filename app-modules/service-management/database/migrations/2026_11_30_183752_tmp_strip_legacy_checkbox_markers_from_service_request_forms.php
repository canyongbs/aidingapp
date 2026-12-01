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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    private const MARKER = 'isLegacyCheckbox';

    /**
     * Strips the unused `isLegacyCheckbox` marker that the checkbox to checkboxes conversion added to field configs and form content.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $fields = DB::table('service_request_form_fields')
                ->whereRaw('config::text like ?', ['%"' . self::MARKER . '"%'])
                ->lazyById();

            foreach ($fields as $field) {
                $config = json_decode($field->config, associative: true);

                if (! is_array($config)) {
                    continue;
                }

                unset($config[self::MARKER]);

                DB::table('service_request_form_fields')
                    ->where('id', $field->id)
                    ->update(['config' => json_encode($config)]);
            }

            foreach (['service_request_forms', 'service_request_form_steps'] as $table) {
                $rows = DB::table($table)
                    ->whereRaw('content::text like ?', ['%"' . self::MARKER . '"%'])
                    ->lazyById();

                foreach ($rows as $row) {
                    $content = json_decode($row->content, associative: true);

                    if (! is_array($content)) {
                        continue;
                    }

                    DB::table($table)
                        ->where('id', $row->id)
                        ->update(['content' => json_encode($this->withoutMarker($content))]);
                }
            }
        });
    }

    /**
     * The marker is no longer read, so there is nothing to restore.
     */
    public function down(): void {}

    /**
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    private function withoutMarker(array $node): array
    {
        if (($node['type'] ?? null) === 'customBlock' && is_array($node['attrs']['config'] ?? null)) {
            unset($node['attrs']['config'][self::MARKER]);
        }

        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->withoutMarker($value);
            }
        }

        return $node;
    }
};
