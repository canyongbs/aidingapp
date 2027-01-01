<!--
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
-->
<script setup>
    import BaseBadge from '@common/BaseBadge.vue';
    import BaseButton from '@common/BaseButton.vue';
    import BaseSearchInput from '@common/BaseSearchInput.vue';
    import Breadcrumbs from '@common/portal/Breadcrumbs.vue';
    import EmptyState from '@common/portal/EmptyState.vue';
    import Page from '@common/portal/Page.vue';
    import Pagination from '@common/portal/Pagination.vue';
    import Tabs from '@common/portal/Tabs.vue';
    import { MagnifyingGlassIcon, WrenchScrewdriverIcon } from '@heroicons/vue/24/outline';
    import { computed, ref, watch } from 'vue';
    import LoadFailedState from '../Components/LoadFailedState.vue';
    import ServiceRequestsTable from '../Components/ServiceRequests/ServiceRequestsTable.vue';
    import { NEEDS_REPLY_STATUS } from '../Components/ServiceRequests/serviceRequestStatuses.js';
    import { usePaginatedEnvelope } from '../Composables/usePaginatedEnvelope.js';
    import { apiGet } from '../Services/api.js';
    import { useServiceRequestsData } from './loaders.js';

    const DEFAULT_TAB = 'all';

    // Page 1 of every request arrives via the route data loader; any other view is fetched on demand.
    const { data: initialData } = useServiceRequestsData();

    const tab = ref(DEFAULT_TAB);
    const search = ref('');

    const appliedSearch = computed(() => search.value.trim());

    const { currentPage, shownEnvelope, isFetching, loadFailed, pagination, refetch } = usePaginatedEnvelope({
        initialEnvelope: initialData,
        usesInitialEnvelope: (page) => tab.value === DEFAULT_TAB && page === 1 && appliedSearch.value === '',
        key: (page) => ['knowledge-management', 'service-requests', tab.value, page, appliedSearch.value],
        query: (page) =>
            apiGet('/service-requests', {
                tab: tab.value,
                page,
                search: appliedSearch.value || undefined,
            }),
    });

    watch([tab, appliedSearch], () => {
        currentPage.value = 1;
    });

    const serviceRequests = computed(() => shownEnvelope.value?.data ?? []);
    const counts = computed(() => shownEnvelope.value?.counts ?? { all: 0, open: 0, closed: 0 });
    const needsReplyCount = computed(() => shownEnvelope.value?.needs_reply_count ?? 0);

    const tabs = computed(() => [
        { value: 'all', label: 'All requests', badge: counts.value.all },
        { value: 'open', label: 'Open', badge: counts.value.open },
        { value: 'closed', label: 'Closed', badge: counts.value.closed },
    ]);

    const hasRequestsInTab = computed(() => counts.value[tab.value] > 0);
    const showsEmptyState = computed(() => loadFailed.value || serviceRequests.value.length === 0);
</script>

<template>
    <Page hero-gradient>
        <template #heading>My requests</template>

        <template v-if="needsReplyCount > 0" #headingBadge>
            <BaseBadge size="lg" :icon="NEEDS_REPLY_STATUS.icon">
                {{ NEEDS_REPLY_STATUS.label }}
                <span class="ml-1 rounded bg-brand-100 px-1.5 text-xs font-semibold">{{ needsReplyCount }}</span>
            </BaseBadge>
        </template>

        <template #breadcrumbs>
            <Breadcrumbs :currentCrumb="'Service'" />
        </template>

        <template #overlap>
            <ServiceRequestsTable
                :id="`service-requests-panel-${tab}`"
                role="tabpanel"
                :aria-labelledby="`service-requests-tab-${tab}`"
                :service-requests="serviceRequests"
                :loading="isFetching"
            >
                <template v-if="counts.all > 0" #toolbar>
                    <div class="flex flex-col divide-y divide-gray-200 md:flex-row md:justify-between md:divide-y-0">
                        <Tabs
                            v-model="tab"
                            :tabs="tabs"
                            variant="underline"
                            label="Request tabs"
                            id-prefix="service-requests"
                            class="px-4 sm:px-6"
                        />

                        <div class="px-4 py-3 sm:px-6 md:w-80">
                            <BaseSearchInput
                                v-model="search"
                                :debounce="300"
                                label="Search requests by subject or number"
                                placeholder="Search by subject or number"
                            />
                        </div>
                    </div>
                </template>

                <template v-if="showsEmptyState" #empty>
                    <LoadFailedState v-if="loadFailed" heading="Could not load your requests" @retry="refetch" />

                    <EmptyState
                        role="status"
                        v-else-if="counts.all === 0"
                        :icon="WrenchScrewdriverIcon"
                        :contained="false"
                    >
                        <template #heading>You haven't made any requests yet</template>
                        <template #description>Requests you submit will appear here so you can track them.</template>
                        <template #actions>
                            <BaseButton
                                tag="router-link"
                                :to="{ name: 'create-service-request' }"
                                color="gray"
                                size="md"
                            >
                                New Request
                            </BaseButton>
                        </template>
                    </EmptyState>

                    <EmptyState
                        role="status"
                        v-else-if="!hasRequestsInTab"
                        :icon="WrenchScrewdriverIcon"
                        :contained="false"
                    >
                        <template #heading>{{ tab === 'open' ? 'No open requests' : 'No closed requests' }}</template>
                        <template #description>{{
                            tab === 'open'
                                ? 'All of your requests have been closed.'
                                : 'Requests will appear here once they have been closed.'
                        }}</template>
                    </EmptyState>

                    <EmptyState role="status" v-else :icon="MagnifyingGlassIcon" :contained="false">
                        <template #heading>No requests match your search</template>
                        <template #description>Try a different subject or request number.</template>
                        <template #actions>
                            <BaseButton color="gray" size="md" @click="search = ''">Clear search</BaseButton>
                        </template>
                    </EmptyState>
                </template>

                <template v-if="!showsEmptyState" #footer>
                    <Pagination v-bind="pagination" />
                </template>
            </ServiceRequestsTable>
        </template>
    </Page>
</template>
