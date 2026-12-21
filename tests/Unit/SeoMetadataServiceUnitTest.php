<?php

namespace Tests\Unit;

use App\Services\LegalPageService;
use App\Services\SeoMetadataService;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

class SeoMetadataServiceUnitTest extends TestCase
{
    private function makeRequest(string $uri, string $routeName): Request
    {
        $request = Request::create($uri, 'GET');
        $route = new Route('GET', ltrim(parse_url($uri, PHP_URL_PATH) ?: '/', '/'), fn () => null);
        $route->name($routeName);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    public function test_public_en_and_hi_pages_emit_valid_seo_hreflang_and_json_ld(): void
    {
        $service = new SeoMetadataService(new LegalPageService());

        $cases = [
            // English canonical routes
            ['https://trackmysurvey.com/homepage', 'homepage', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/homepage', 'https://trackmysurvey.com/homepage', 'https://trackmysurvey.com/hi/homepage'],
            ['https://trackmysurvey.com/about', 'about', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/about', 'https://trackmysurvey.com/about', 'https://trackmysurvey.com/hi/about'],
            ['https://trackmysurvey.com/contact', 'contact.show', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/contact', 'https://trackmysurvey.com/contact', 'https://trackmysurvey.com/hi/contact'],
            ['https://trackmysurvey.com/companies', 'companies.index', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/companies', 'https://trackmysurvey.com/companies', 'https://trackmysurvey.com/hi/companies'],
            ['https://trackmysurvey.com/jobs', 'jobs.index', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/jobs', 'https://trackmysurvey.com/jobs', 'https://trackmysurvey.com/hi/jobs'],
            ['https://trackmysurvey.com/privacy', 'privacy', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/privacy-policy', 'https://trackmysurvey.com/privacy-policy', 'https://trackmysurvey.com/hi/privacy-policy'],
            ['https://trackmysurvey.com/terms', 'terms', 'en', 'en_US', 'hi_IN', 'https://trackmysurvey.com/terms-and-conditions', 'https://trackmysurvey.com/terms-and-conditions', 'https://trackmysurvey.com/hi/terms-and-conditions'],

            // Hindi canonical routes
            ['https://trackmysurvey.com/hi/homepage', 'hi.homepage', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/homepage', 'https://trackmysurvey.com/homepage', 'https://trackmysurvey.com/hi/homepage'],
            ['https://trackmysurvey.com/hi/about', 'hi.about', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/about', 'https://trackmysurvey.com/about', 'https://trackmysurvey.com/hi/about'],
            ['https://trackmysurvey.com/hi/contact', 'hi.contact.show', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/contact', 'https://trackmysurvey.com/contact', 'https://trackmysurvey.com/hi/contact'],
            ['https://trackmysurvey.com/hi/companies', 'hi.companies.index', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/companies', 'https://trackmysurvey.com/companies', 'https://trackmysurvey.com/hi/companies'],
            ['https://trackmysurvey.com/hi/jobs', 'hi.jobs.index', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/jobs', 'https://trackmysurvey.com/jobs', 'https://trackmysurvey.com/hi/jobs'],
            ['https://trackmysurvey.com/hi/privacy-policy', 'hi.privacy.policy', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/privacy-policy', 'https://trackmysurvey.com/privacy-policy', 'https://trackmysurvey.com/hi/privacy-policy'],
            ['https://trackmysurvey.com/hi/terms-and-conditions', 'hi.terms.conditions', 'hi', 'hi_IN', 'en_US', 'https://trackmysurvey.com/hi/terms-and-conditions', 'https://trackmysurvey.com/terms-and-conditions', 'https://trackmysurvey.com/hi/terms-and-conditions'],
        ];

        foreach ($cases as [$url, $routeName, $expectedLocale, $expectedOgLocale, $expectedOgAlt, $expectedCanonical, $enAlt, $hiAlt]) {
            $meta = $service->resolve($this->makeRequest($url, $routeName));

            $this->assertSame('index, follow', $meta['robots'], "Robots mismatch for {$routeName}");
            $this->assertSame($expectedLocale, $meta['locale'], "Locale mismatch for {$routeName}");
            $this->assertSame($expectedOgLocale, $meta['og_locale'], "OG locale mismatch for {$routeName}");
            $this->assertSame($expectedOgAlt, $meta['og_locale_alternate'], "OG alternate locale mismatch for {$routeName}");
            $this->assertSame($expectedCanonical, $meta['canonical'], "Canonical mismatch for {$routeName}");
            $this->assertSame(
                [
                    'en' => $enAlt,
                    'hi' => $hiAlt,
                    'x-default' => $enAlt,
                ],
                $meta['alternates'],
                "Hreflang alternates mismatch for {$routeName}"
            );

            $this->assertGreaterThanOrEqual(35, mb_strlen($meta['title']), "Title too short for {$routeName}: {$meta['title']}");
            $this->assertLessThanOrEqual(70, mb_strlen($meta['title']), "Title too long for {$routeName}: {$meta['title']}");
            $this->assertGreaterThanOrEqual(110, mb_strlen($meta['description']), "Description too short for {$routeName}: {$meta['description']}");
            $this->assertLessThanOrEqual(170, mb_strlen($meta['description']), "Description too long for {$routeName}: {$meta['description']}");
            $this->assertNotEmpty($meta['schemas'], "Schemas missing for {$routeName}");

            $encoded = json_encode($meta['schemas'][0], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $this->assertStringContainsString('"inLanguage":"' . $expectedLocale . '"', $encoded, "Schema inLanguage mismatch for {$routeName}");
            $this->assertStringNotContainsString('HowTo', $encoded);
            $this->assertStringNotContainsString('FAQPage', $encoded);
            $this->assertStringNotContainsString('TO CONFIRM', $encoded);
            $this->assertStringNotContainsString('[Business Name]', $encoded);
        }
    }

    public function test_filtered_jobs_and_private_routes_are_marked_noindex_without_hreflang(): void
    {
        $service = new SeoMetadataService(new LegalPageService());

        foreach ([
            ['https://trackmysurvey.com/jobs?search=surveyor', 'jobs.index', 'https://trackmysurvey.com/jobs'],
            ['https://trackmysurvey.com/hi/jobs?search=surveyor', 'hi.jobs.index', 'https://trackmysurvey.com/hi/jobs'],
        ] as [$url, $routeName, $expectedCanonical]) {
            $filteredJobs = $service->resolve($this->makeRequest($url, $routeName));
            $this->assertSame('noindex, follow', $filteredJobs['robots'], "Expected noindex, follow for {$url}");
            $this->assertSame($expectedCanonical, $filteredJobs['canonical']);
            $this->assertSame([], $filteredJobs['alternates'], "Expected empty hreflang alternates for {$url}");
        }

        foreach ([
            ['https://trackmysurvey.com/login', 'login'],
            ['https://trackmysurvey.com/register', 'register'],
            ['https://trackmysurvey.com/admin/dashboard', 'admin.dashboard'],
            ['https://trackmysurvey.com/member/dashboard', 'member.dashboard'],
            ['https://trackmysurvey.com/super/dashboard', 'super.dashboard'],
        ] as [$url, $routeName]) {
            $meta = $service->resolve($this->makeRequest($url, $routeName));
            $this->assertSame('noindex, nofollow', $meta['robots'], "Expected noindex, nofollow for {$url}");
            $this->assertSame([], $meta['schemas']);
            $this->assertSame([], $meta['alternates']);
        }
    }
}
