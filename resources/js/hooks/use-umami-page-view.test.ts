import { describe, expect, it } from 'vite-plus/test';
import { pageViewAddress } from './use-umami-page-view';

const origin = 'https://app.example.com';

describe('pageViewAddress', () => {
    it('keeps campaign tags and drops every other query value', () => {
        expect(
            pageViewAddress(
                '/register',
                '?email=a%40example.com&utm_source=site&token=secret',
                'https://example.com/pricing/?ref=secret',
                origin,
            ),
        ).toEqual({
            url: '/register?utm_source=site',
            referrer: 'https://example.com',
        });
    });

    it('reports no referrer from this application or when there is none', () => {
        for (const referrer of [`${origin}/reset-password/secret`, '']) {
            expect(pageViewAddress('/login', '', referrer, origin)).toEqual({
                url: '/login',
                referrer: '',
            });
        }
    });
});
