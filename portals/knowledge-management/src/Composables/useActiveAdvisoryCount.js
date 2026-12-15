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
import { useQuery, useQueryCache } from '@pinia/colada';
import { storeToRefs } from 'pinia';
import { computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import { apiGet } from '../Services/api.js';
import { useAuthStore } from '../Stores/auth.js';
import { useFeatureStore } from '../Stores/feature.js';

const REFRESH_INTERVAL = 1000 * 60;

/**
 * The number of active advisories the visitor can see, refreshed every minute, on navigation and when the window regains
 * focus so it follows advisories as they become active or are resolved. A change invalidates the cached advisory lists
 * so the Advisories page agrees with it.
 */
export function useActiveAdvisoryCount() {
    const { isAdvisoryEnabled } = storeToRefs(useFeatureStore());
    const { requiresAuthentication, userIsAuthenticated } = storeToRefs(useAuthStore());

    const isAvailable = () => isAdvisoryEnabled.value && (!requiresAuthentication.value || userIsAuthenticated.value);

    const countQuery = useQuery({
        key: ['knowledge-management', 'active-advisory-count'],
        query: () => apiGet('/advisories/active-count'),
        enabled: isAvailable,
        staleTime: REFRESH_INTERVAL / 2,
    });

    const queryCache = useQueryCache();

    watch(
        () => countQuery.data.value?.count,
        (count, previousCount) => {
            if (previousCount !== undefined && count !== previousCount) {
                queryCache.invalidateQueries({ key: ['knowledge-management', 'advisories'] });
            }
        },
    );

    const route = useRoute();

    watch(
        () => route.path,
        () => {
            if (isAvailable()) {
                countQuery.refresh();
            }
        },
    );

    let timer = null;

    onMounted(() => {
        timer = setInterval(() => {
            if (isAvailable()) {
                countQuery.refresh();
            }
        }, REFRESH_INTERVAL);
    });

    onUnmounted(() => clearInterval(timer));

    return computed(() => (isAvailable() ? (countQuery.data.value?.count ?? 0) : 0));
}
