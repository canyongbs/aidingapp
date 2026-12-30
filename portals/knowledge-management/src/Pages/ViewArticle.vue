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
    import ArticleAttachments from '@common/portal/article/ArticleAttachments.vue';
    import ArticleContent from '@common/portal/article/ArticleContent.vue';
    import ArticleFeedback from '@common/portal/article/ArticleFeedback.vue';
    import ArticleMeta from '@common/portal/article/ArticleMeta.vue';
    import Breadcrumbs from '@common/portal/Breadcrumbs.vue';
    import EmptyState from '@common/portal/EmptyState.vue';
    import Page from '@common/portal/Page.vue';
    import PageCard from '@common/portal/PageCard.vue';
    import Tags from '@common/portal/Tags.vue';
    import truncate from 'lodash/truncate';
    import { storeToRefs } from 'pinia';
    import { computed, ref, watch } from 'vue';
    import { useRoute, useRouter } from 'vue-router';
    import ArticleTableOfContents from '../Components/Articles/ArticleTableOfContents.vue';
    import { apiPost } from '../Services/api.js';
    import formatDateTime from '../Services/FormatDateTime.js';
    import { articleRoute, categoryRoute } from '../Services/KnowledgeBaseRoutes.js';
    import openAncestorDetails from '../Services/OpenAncestorDetails.js';
    import { useConfigStore } from '../Stores/config.js';
    import { useArticleData } from './loaders.js';

    const route = useRoute();
    const router = useRouter();

    const { data: articleData } = useArticleData();

    const { homepageRedesignEnabled } = storeToRefs(useConfigStore());

    const category = computed(() => articleData.value?.category ?? null);
    const article = computed(() => articleData.value?.article ?? null);
    const parentCategory = computed(() => articleData.value?.category?.parentCategory ?? null);
    const portalViewCount = computed(() => articleData.value?.portal_view_count ?? 0);
    const tableOfContents = computed(() => articleData.value?.table_of_contents ?? []);

    const articleContent = ref(null);
    const feedback = ref(null);
    const helpfulVotePercentage = ref(0);

    watch(
        articleData,
        (data) => {
            feedback.value = data?.article?.vote ? data.article.vote.is_helpful : null;
            helpfulVotePercentage.value = data?.helpful_vote_percentage ?? 0;

            if (data?.category && data.article) {
                const canonicalRoute = articleRoute(data.article, data.category);

                if (router.resolve(canonicalRoute).path !== route.path) {
                    router.replace({ ...canonicalRoute, hash: route.hash });
                }
            }
        },
        { immediate: true },
    );

    const breadcrumbs = computed(() => {
        if (article.value && category.value) {
            const breadcrumbsList = [];

            if (parentCategory.value) {
                const parentRoute = categoryRoute(parentCategory.value);

                breadcrumbsList.push({
                    name: parentCategory.value.name,
                    route: parentRoute.name,
                    params: parentRoute.params,
                });
            }

            const currentCategoryRoute = categoryRoute(category.value);

            breadcrumbsList.push({
                name: category.value.name,
                route: currentCategoryRoute.name,
                params: currentCategoryRoute.params,
            });

            return breadcrumbsList;
        }

        return [];
    });

    const currentCrumb = computed(() => (article.value ? truncate(article.value.name, { length: 16 }) : 'Not Found'));

    function navigateToHeading(id) {
        const heading = articleContent.value?.$el.querySelector(`#${CSS.escape(id)}`);

        if (!heading) {
            return;
        }

        openAncestorDetails(heading);

        heading.setAttribute('tabindex', '-1');
        heading.focus({ preventScroll: true });

        heading.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });

        // Update the URL without a route change, which would reload the article.
        const resolved = router.resolve({ path: route.path, query: route.query, hash: `#${id}` });
        const state = { ...window.history.state };

        if (state.current) {
            state.current = resolved.fullPath;
        }

        window.history.replaceState(state, '', resolved.href);
    }

    async function toggleFeedback(type) {
        try {
            const data = await apiPost('/knowledge_base_article_vote/store', {
                article_vote: feedback.value === type ? null : type,
                article_id: article.value.id,
            });

            if (Object.prototype.hasOwnProperty.call(data, 'is_helpful') && data.is_helpful !== null) {
                feedback.value = data.is_helpful;
            } else {
                feedback.value = null;
            }

            helpfulVotePercentage.value = data.helpful_vote_percentage;
        } catch (error) {
            console.error('Error submitting feedback:', error);
        }
    }
</script>

<template>
    <Page v-if="category && article" :hero-gradient="homepageRedesignEnabled">
        <template #heading>
            {{ article.name }}
        </template>

        <template #description>
            <ArticleMeta :viewCount="portalViewCount" :lastUpdated="formatDateTime(article.lastUpdated) ?? '—'" />
        </template>

        <template #belowHeaderContent>
            <Tags :tags="article.tags" :featured="article.featured" variant="hero" />
        </template>

        <template #breadcrumbs>
            <Breadcrumbs :breadcrumbs="breadcrumbs" :currentCrumb="currentCrumb" />
        </template>

        <PageCard v-if="article.attachments && article.attachments.length > 0">
            <ArticleAttachments :attachments="article.attachments" />
        </PageCard>

        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-950/5">
            <ArticleTableOfContents
                v-if="tableOfContents.length > 0"
                :headings="tableOfContents"
                collapsible
                class="border-b border-gray-200 lg:hidden"
                @navigate="navigateToHeading"
            />

            <div class="lg:flex">
                <div class="flex min-w-0 flex-1 flex-col gap-y-6 p-6 sm:p-8">
                    <ArticleContent
                        ref="articleContent"
                        v-code-blocks
                        :content="article.content"
                        class="max-w-none! [&>:first-child]:mt-0!"
                    />

                    <ArticleFeedback
                        :feedback="feedback"
                        :helpfulVotePercentage="helpfulVotePercentage"
                        class="max-w-none!"
                        @toggle-feedback="toggleFeedback"
                    />
                </div>

                <aside
                    v-if="tableOfContents.length > 0"
                    class="hidden w-72 shrink-0 border-s border-gray-200 lg:block xl:w-80"
                >
                    <ArticleTableOfContents
                        :headings="tableOfContents"
                        class="sticky top-16 max-h-[calc(100dvh-4rem)] overflow-y-auto p-8"
                        @navigate="navigateToHeading"
                    />
                </aside>
            </div>
        </div>
    </Page>

    <Page v-if="!category || !article" :hero-gradient="homepageRedesignEnabled">
        <template #heading> 404 Not Found </template>

        <EmptyState>
            <template #heading>Article Not Found</template>
            <template #description>The article you are looking for does not exist or has been removed.</template>
            <template #actions>
                <BaseButton tag="router-link" :to="{ name: 'home' }" color="gray" size="md"> Return Home </BaseButton>
            </template>
        </EmptyState>
    </Page>
</template>
