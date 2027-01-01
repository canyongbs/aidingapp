<!--
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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
-->
<script setup>
    import BaseTable from '@common/BaseTable.vue';
    import BaseTableBody from '@common/BaseTableBody.vue';
    import BaseTableCell from '@common/BaseTableCell.vue';
    import BaseTableHeader from '@common/BaseTableHeader.vue';
    import BaseTableHeaderCell from '@common/BaseTableHeaderCell.vue';
    import BaseTableRow from '@common/BaseTableRow.vue';
    import { ArrowDownIcon, ChevronRightIcon } from '@heroicons/vue/20/solid';
    import { WrenchScrewdriverIcon } from '@heroicons/vue/24/outline';
    import { useRouter } from 'vue-router';
    import formatDateTime from '../../Services/FormatDateTime.js';
    import ServiceRequestNumber from './ServiceRequestNumber.vue';
    import ServiceRequestStatusBadge from './ServiceRequestStatusBadge.vue';

    defineProps({
        serviceRequests: {
            type: Array,
            required: true,
        },
        loading: {
            type: Boolean,
            default: false,
        },
    });

    const router = useRouter();

    function detailsRoute(serviceRequest) {
        return { name: 'view-service-request', params: { serviceRequestId: serviceRequest.id } };
    }

    function openRequest(event, serviceRequest) {
        if (event.target.closest('a, button')) {
            return;
        }

        router.push(detailsRoute(serviceRequest));
    }
</script>

<template>
    <BaseTable :loading="loading" flush-toolbar>
        <template v-if="$slots.toolbar" #toolbar>
            <slot name="toolbar" />
        </template>

        <template v-if="$slots.empty" #empty>
            <slot name="empty" />
        </template>

        <template v-if="$slots.footer" #footer>
            <slot name="footer" />
        </template>

        <template #stacked>
            <ul class="divide-y divide-gray-200">
                <li
                    v-for="serviceRequest in serviceRequests"
                    :key="serviceRequest.id"
                    class="flex cursor-pointer flex-col gap-y-2 p-4 transition-colors duration-100 hover:bg-gray-50/70"
                    @click="openRequest($event, serviceRequest)"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <ServiceRequestStatusBadge v-if="serviceRequest.status" :status="serviceRequest.status" />
                        <time :datetime="serviceRequest.last_updated_at" class="ml-auto text-sm text-gray-500">
                            {{ formatDateTime(serviceRequest.last_updated_at, { compact: true }) }}
                        </time>
                    </div>

                    <div class="flex items-center justify-between gap-x-3">
                        <router-link
                            :to="detailsRoute(serviceRequest)"
                            class="line-clamp-3 min-w-0 wrap-anywhere text-base font-semibold text-gray-950 hover:text-brand-700"
                        >
                            {{ serviceRequest.title ?? 'Untitled request' }}
                        </router-link>
                        <ChevronRightIcon class="size-5 shrink-0 text-gray-400" aria-hidden="true" />
                    </div>

                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-gray-500">
                        <span v-if="serviceRequest.type_name">{{ serviceRequest.type_name }}</span>
                        <ServiceRequestNumber :number="serviceRequest.number" />
                    </div>
                </li>
            </ul>
        </template>

        <BaseTableHeader>
            <tr>
                <BaseTableHeaderCell class="w-full">Request</BaseTableHeaderCell>
                <BaseTableHeaderCell>Status</BaseTableHeaderCell>
                <BaseTableHeaderCell class="whitespace-nowrap" aria-sort="descending">
                    <span class="inline-flex items-center gap-1">
                        Last updated
                        <ArrowDownIcon class="size-4" aria-hidden="true" />
                    </span>
                </BaseTableHeaderCell>
                <td></td>
            </tr>
        </BaseTableHeader>
        <BaseTableBody>
            <BaseTableRow
                v-for="(serviceRequest, idx) in serviceRequests"
                :key="serviceRequest.id"
                :delay="idx * 30"
                class="cursor-pointer"
                @click="openRequest($event, serviceRequest)"
            >
                <BaseTableCell class="align-middle!">
                    <div class="flex items-center gap-4">
                        <span
                            class="flex size-12 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600"
                            aria-hidden="true"
                        >
                            <span v-if="serviceRequest.icon" v-html="serviceRequest.icon" class="[&>svg]:size-6"></span>
                            <WrenchScrewdriverIcon v-else class="size-6" />
                        </span>

                        <div class="flex min-w-0 flex-col gap-y-1.5">
                            <router-link
                                :to="detailsRoute(serviceRequest)"
                                class="line-clamp-2 wrap-anywhere text-base font-semibold text-gray-950 hover:text-brand-700"
                            >
                                {{ serviceRequest.title ?? 'Untitled request' }}
                            </router-link>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm text-gray-500">
                                <span v-if="serviceRequest.type_name">{{ serviceRequest.type_name }}</span>
                                <ServiceRequestNumber :number="serviceRequest.number" />
                            </div>
                        </div>
                    </div>
                </BaseTableCell>

                <BaseTableCell class="whitespace-nowrap align-middle!">
                    <ServiceRequestStatusBadge v-if="serviceRequest.status" :status="serviceRequest.status" />
                    <span v-else class="text-sm text-gray-400">—</span>
                </BaseTableCell>

                <BaseTableCell class="whitespace-nowrap align-middle! text-sm text-gray-700">
                    <time :datetime="serviceRequest.last_updated_at">
                        <span class="block">{{
                            formatDateTime(serviceRequest.last_updated_at, { dateOnly: true })
                        }}</span>
                        <span class="block text-gray-500">{{
                            formatDateTime(serviceRequest.last_updated_at, { timeOnly: true })
                        }}</span>
                    </time>
                </BaseTableCell>

                <BaseTableCell class="align-middle!">
                    <ChevronRightIcon class="size-5 text-gray-400" aria-hidden="true" />
                </BaseTableCell>
            </BaseTableRow>
        </BaseTableBody>
    </BaseTable>
</template>
