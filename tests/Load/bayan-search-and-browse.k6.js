/**
 * BAYAN Phase 1 MVP — k6 Load & P95 Latency Stress Verification Script (SC-001, SC-007)
 *
 * Exercises public language discovery, paginated browsing, simultaneous 4-vector search
 * (Questions, Answers, Tags, Categories) across Arabic (RTL) and English (LTR), and
 * question detail reads (including Q3 default-language fallback).
 *
 * Usage:
 *   BASE_URL=http://bayan-backend.test k6 run tests/Load/bayan-search-and-browse.k6.js
 */
import http from 'k6/http';
import { check, group, sleep } from 'k6';

const BASE_URL = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(
    /\/+$/,
    '',
);

export const options = {
    scenarios: {
        public_search_and_discovery: {
            executor: 'ramping-vus',
            startVUs: 1,
            stages: [
                { duration: '15s', target: 15 },
                { duration: '30s', target: 30 },
                { duration: '10s', target: 0 },
            ],
            gracefulRampDown: '5s',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<200'],
        'http_req_duration{endpoint:search_4vector}': ['p(95)<200'],
        'http_req_duration{endpoint:questions_browse}': ['p(95)<200'],
    },
};

const ARABIC_SEARCH_TERMS = ['السببية', 'المعرفة', 'الوحي', 'الاستدلال'];
const ENGLISH_SEARCH_TERMS = [
    'causality',
    'epistemology',
    'revelation',
    'proof',
];

export default function () {
    const headers = {
        Accept: 'application/json',
    };

    group('1. Active languages & taxonomy discovery', () => {
        const langRes = http.get(`${BASE_URL}/api/v1/languages`, {
            headers,
            tags: { endpoint: 'languages' },
        });
        check(langRes, {
            'languages returns 200': (r) => r.status === 200,
        });
    });

    let sampleQuestionId = null;

    group('2. Paginated Arabic & English browse', () => {
        const browseRes = http.get(
            `${BASE_URL}/api/v1/questions?lang=ar&per_page=15`,
            {
                headers,
                tags: { endpoint: 'questions_browse' },
            },
        );

        check(browseRes, {
            'browse returns 200': (r) => r.status === 200,
        });

        try {
            const payload = browseRes.json();
            if (
                payload &&
                Array.isArray(payload.data) &&
                payload.data.length > 0
            ) {
                sampleQuestionId = payload.data[0].id;
            }
        } catch {
            sampleQuestionId = null;
        }
    });

    group('3. Simultaneous 4-vector search (< 200ms P95)', () => {
        const arTerm = ARABIC_SEARCH_TERMS[__ITER % ARABIC_SEARCH_TERMS.length];
        const enTerm =
            ENGLISH_SEARCH_TERMS[__ITER % ENGLISH_SEARCH_TERMS.length];

        const arSearchRes = http.get(
            `${BASE_URL}/api/v1/search?lang=ar&q=${encodeURIComponent(arTerm)}`,
            {
                headers,
                tags: { endpoint: 'search_4vector' },
            },
        );
        check(arSearchRes, {
            'Arabic 4-vector search returns 200': (r) => r.status === 200,
        });

        const enSearchRes = http.get(
            `${BASE_URL}/api/v1/search?lang=en&q=${encodeURIComponent(enTerm)}`,
            {
                headers,
                tags: { endpoint: 'search_4vector' },
            },
        );
        check(enSearchRes, {
            'English 4-vector search returns 200': (r) => r.status === 200,
        });
    });

    if (sampleQuestionId !== null) {
        group('4. Question detail & Q3 language fallback', () => {
            const detailAr = http.get(
                `${BASE_URL}/api/v1/questions/${sampleQuestionId}?lang=ar`,
                {
                    headers,
                    tags: { endpoint: 'question_detail' },
                },
            );
            check(detailAr, {
                'Arabic question detail returns 200': (r) => r.status === 200,
            });

            const detailEn = http.get(
                `${BASE_URL}/api/v1/questions/${sampleQuestionId}?lang=en`,
                {
                    headers,
                    tags: { endpoint: 'question_detail' },
                },
            );
            check(detailEn, {
                'English question detail (or Q3 fallback) returns 200': (r) =>
                    r.status === 200,
            });
        });
    }

    sleep(0.3);
}
