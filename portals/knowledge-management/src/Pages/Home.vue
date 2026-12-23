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
    import BaseButton from '@common/BaseButton.vue';
    import BaseCallout from '@common/BaseCallout.vue';
    import Breadcrumbs from '@common/portal/Breadcrumbs.vue';
    import HeroSearch from '@common/portal/HeroSearch.vue';
    import HelpCenter from '@common/portal/home/HelpCenter.vue';
    import Page from '@common/portal/Page.vue';
    import SearchResults from '@common/portal/SearchResults.vue';
    import { ArrowRightIcon } from '@heroicons/vue/16/solid';
    import { storeToRefs } from 'pinia';
    import { computed } from 'vue';
    import { describeActiveAdvisoryCount } from '../Components/Advisories/advisoryPresentation.js';
    import { useActiveAdvisoryCount } from '../Composables/useActiveAdvisoryCount.js';
    import { useKnowledgeManagementSearch } from '../Composables/useKnowledgeManagementSearch.js';
    import { categoryRoute } from '../Services/KnowledgeBaseRoutes.js';
    import { useAuthStore } from '../Stores/auth.js';
    import { useConfigStore } from '../Stores/config.js';
    import { useCategoriesData, useTagsData } from './loaders.js';

    const { data: categories } = useCategoriesData();
    const { data: tags } = useTagsData();

    const { homepageRedesignEnabled, organizationImage } = storeToRefs(useConfigStore());
    const { user } = storeToRefs(useAuthStore());

    const greeting = computed(() => {
        const firstName = user.value?.first_name?.trim();

        return firstName ? `How can we help you, ${firstName}?` : 'How can we help you?';
    });

    const activeAdvisoryCount = useActiveAdvisoryCount();

    const categoriesWithRoutes = computed(() =>
        Object.values(categories.value ?? {}).map((category) => ({
            ...category,
            key: category.slug,
            to: categoryRoute(category),
        })),
    );

    const {
        searchQuery,
        selectedTags,
        filter,
        loadingResults,
        globalSearchInput,
        isSearchActive,
        orderedFilterTabs,
        toggleTag,
        submitSearch,
        changeSearchFilter,
        searchResultArticles,
        searchResultCategories,
        currentPage,
        lastPage,
        totalArticles,
        fromArticle,
        toArticle,
        fetchNextPage,
        fetchPreviousPage,
        fetchPage,
    } = useKnowledgeManagementSearch();
</script>

<template>
    <Page :hero="homepageRedesignEnabled" :hero-image="organizationImage">
        <template #heading>
            <template v-if="homepageRedesignEnabled">{{ greeting }}</template>
            <template v-else> Need help? </template>
        </template>

        <template #description>
            <template v-if="homepageRedesignEnabled">
                Find answers, explore campus services, or get help from our team.
            </template>
            <template v-else> Search our knowledge base for advice and answers </template>
        </template>

        <template v-if="!homepageRedesignEnabled" #breadcrumbs>
            <Breadcrumbs currentCrumb="Home" />
        </template>

        <template #belowHeaderContent>
            <HeroSearch
                ref="globalSearchInput"
                v-model="searchQuery"
                :tags="tags ?? {}"
                :selectedTags="selectedTags"
                :solid="homepageRedesignEnabled"
                :placeholder="homepageRedesignEnabled ? 'Search articles and categories' : undefined"
                @toggle-tag="toggleTag"
                @search="submitSearch"
            />
        </template>

        <BaseCallout
            v-if="activeAdvisoryCount > 0"
            tone="warning"
            title="Active advisories"
            :description="describeActiveAdvisoryCount(activeAdvisoryCount)"
            class="mb-2"
        >
            <template #actions>
                <BaseButton
                    tag="router-link"
                    :to="{ name: 'advisories' }"
                    color="gray"
                    size="md"
                    :icon="ArrowRightIcon"
                    icon-position="after"
                >
                    View advisories
                </BaseButton>
            </template>
        </BaseCallout>

        <SearchResults
            v-if="isSearchActive"
            :searchQuery="searchQuery"
            :articles="searchResultArticles"
            :categories="searchResultCategories"
            :loadingResults="loadingResults"
            :filter-tabs="orderedFilterTabs"
            @change-filter="changeSearchFilter"
            :selected-filter="filter"
            :currentPage="currentPage"
            :lastPage="lastPage"
            :fromItem="fromArticle"
            :toItem="toArticle"
            :totalItems="totalArticles"
            @fetchNextPage="fetchNextPage"
            @fetchPreviousPage="fetchPreviousPage"
            @fetchPage="fetchPage"
        >
        </SearchResults>

        <HelpCenter v-else :categories="categoriesWithRoutes"></HelpCenter>
    </Page>
</template>
