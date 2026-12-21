<?php

namespace App\Services;

use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Resolves route-aware bilingual (English & Hindi) SEO metadata, self-referencing
 * canonical URLs, hreflang alternates, robots directives, Open Graph/Twitter tags,
 * and verified Schema.org JSON-LD blocks for Blade HTML and Inertia navigations.
 */
class SeoMetadataService
{
    private const BRAND_NAME = 'Track My Survey';
    private const BRAND_ALT_NAME = 'TrackMySurvey';
    private const SUPPORT_EMAIL = 'support@trackmysurvey.com';
    private const DEFAULT_OG_IMAGE_PATH = '/images/Logo_1.jpeg';

    /**
     * URL prefixes that must always remain excluded from search indexing.
     *
     * @var array<int, string>
     */
    private const NOINDEX_PATTERNS = [
        'super',
        'super/*',
        'admin',
        'admin/*',
        'member',
        'member/*',
        'calling-team',
        'calling-team/*',
        'profile',
        'profile/*',
        'login',
        'register',
        'surveyor/login',
        'driver/login',
        'draftman/login',
        'verify',
        'member-verify',
        'forget-password',
        'forgot-password',
        'super-forget-password',
        'reset-password/*',
        'super-reset-password/*',
        'verify-email',
        'verify-email/*',
        'confirm-password',
        'check-email',
        'super-check-email',
        'emulate/*',
        'signed/*',
        'survey/*',
        'docs/api',
        'docs/api/*',
        'api/*',
        'migrate',
        'seed',
        'clear',
        'up',
    ];

    public function __construct(private readonly LegalPageService $legalPageService) {}

    /**
     * Resolve complete bilingual SEO metadata for the current HTTP request.
     *
     * @return array<string, mixed>
     */
    public function resolve(Request $request): array
    {
        $origin = $this->resolveOrigin($request);
        $locale = ($request->is('hi') || $request->is('hi/*')) ? 'hi' : 'en';
        $routeName = (string) ($request->route()?->getName() ?? '');
        $ogImage = $origin . self::DEFAULT_OG_IMAGE_PATH;
        $path = '/' . ltrim($request->path(), '/');

        $ogLocale = $locale === 'hi' ? 'hi_IN' : 'en_US';
        $ogLocaleAlternate = $locale === 'hi' ? 'en_US' : 'hi_IN';

        if ($this->isNoindexPath($request, $routeName)) {
            $cleanUrl = $origin . ($path === '/' ? '' : $path);

            return [
                'locale' => $locale,
                'title' => self::BRAND_NAME,
                'description' => $locale === 'hi'
                    ? 'Track My Survey वर्कस्पेस पोर्टल और अकाउंट लॉगिन।'
                    : 'Track My Survey workspace portal and account access.',
                'robots' => 'noindex, nofollow',
                'canonical' => $cleanUrl,
                'alternates' => [],
                'og_locale' => $ogLocale,
                'og_locale_alternate' => $ogLocaleAlternate,
                'og_type' => 'website',
                'og_image' => $ogImage,
                'twitter_card' => 'summary',
                'site_name' => self::BRAND_NAME,
                'origin' => $origin,
                'schemas' => [],
                'noscript_summary' => null,
            ];
        }

        $normalizedRoute = preg_replace('/^hi\./', '', $routeName) ?? $routeName;

        return match ($normalizedRoute) {
            'home', 'homepage' => $this->homepageMeta($origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'jobs.index' => $this->jobsMeta($request, $origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'companies.index' => $this->companiesMeta($origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'about' => $this->aboutMeta($origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'contact.show' => $this->contactMeta($origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'privacy', 'privacy.policy' => $this->legalMeta(LegalPageService::PRIVACY_POLICY, $origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            'terms', 'terms.conditions' => $this->legalMeta(LegalPageService::TERMS_AND_CONDITIONS, $origin, $ogImage, $locale, $ogLocale, $ogLocaleAlternate),
            default => [
                'locale' => $locale,
                'title' => self::BRAND_NAME,
                'description' => $locale === 'hi'
                    ? 'Track My Survey — सर्वे टीम और फील्ड काम मैनेजमेंट सॉफ्टवेयर।'
                    : 'Track My Survey — Surveying Business Management & Field Operations Software.',
                'robots' => 'noindex, follow',
                'canonical' => $origin . ($path === '/' ? '/homepage' : $path),
                'alternates' => [],
                'og_locale' => $ogLocale,
                'og_locale_alternate' => $ogLocaleAlternate,
                'og_type' => 'website',
                'og_image' => $ogImage,
                'twitter_card' => 'summary_large_image',
                'site_name' => self::BRAND_NAME,
                'origin' => $origin,
                'schemas' => [],
                'noscript_summary' => null,
            ],
        };
    }

    /**
     * Resolve the public base origin, preferring the request host so both local and production URLs validate.
     */
    public function resolveOrigin(Request $request): string
    {
        $requestOrigin = rtrim($request->getSchemeAndHttpHost(), '/');
        if ($requestOrigin !== '' && !str_contains($requestOrigin, 'localhost')) {
            return $requestOrigin;
        }

        $configUrl = rtrim((string) config('app.url', ''), '/');
        if ($configUrl !== '' && $configUrl !== 'http://localhost') {
            return $configUrl;
        }

        return $requestOrigin !== '' ? $requestOrigin : 'https://trackmysurvey.com';
    }

    /**
     * Build the bidirectional hreflang alternate URL map for a canonical public path.
     *
     * @return array<string, string>
     */
    private function buildAlternates(string $origin, string $enPath): array
    {
        $enUrl = $origin . $enPath;
        $hiUrl = $origin . '/hi' . $enPath;

        return [
            'en' => $enUrl,
            'hi' => $hiUrl,
            'x-default' => $enUrl,
        ];
    }

    private function isNoindexPath(Request $request, string $routeName): bool
    {
        foreach (self::NOINDEX_PATTERNS as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        $noindexRoutes = [
            'login',
            'register',
            'auth.login',
            'member.verify',
            'admin.login',
            'doer.login',
            'surveyor.login',
            'driver.login',
            'draftman.login',
            'password.request',
            'super.password.request',
            'password.reset',
            'super.password.reset',
            'password.email',
            'super.password.email',
            'password.update',
            'super.password.update',
        ];

        return in_array($routeName, $noindexRoutes, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function homepageMeta(string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $enPath = '/homepage';
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;

        $title = $isHi
            ? 'Track My Survey: सर्वे टीम और फील्ड काम मैनेजमेंट सॉफ्टवेयर'
            : 'Track My Survey: Simple Survey Team & Field Tracking App';
        $description = $isHi
            ? 'लैंड सर्वे प्रोजेक्ट, Google Maps लाइव टीम ट्रैकिंग, GPS हाजिरी, गाड़ी, फ्यूल, CAD ड्राइंग अप्रूवल और बिलिंग को एक आसान प्लेटफॉर्म में मैनेज करें।'
            : 'Manage land survey projects, live Google Maps team tracking, GPS attendance, vehicles, fuel, CAD approvals, and billing in one simple platform.';

        $featureList = $isHi
            ? [
                'सभी प्रोजेक्ट एक ही डैशबोर्ड पर',
                'Google Maps पर लाइव टीम लोकेशन',
                'रोज़ का रूट और मूवमेंट ट्रैकिंग',
                'सर्वे टीम मैनेजमेंट',
                'ड्राइवर और गाड़ी मैनेजमेंट',
                'रोज़ के काम और प्रोग्रेस का रिकॉर्ड',
                'साइट फोटो और जरूरी दस्तावेज़',
                'सुपरवाइजर और एडमिन डैशबोर्ड',
                'कई शहरों और लोकेशन का मैनेजमेंट',
            ]
            : [
                'All Projects in One Dashboard',
                'Live Team Location on Google Maps',
                'Daily Route & Movement Tracking',
                'Survey Team Management',
                'Driver & Vehicle Management',
                'Daily Work & Progress Logs',
                'Site Photos & Documents',
                'Supervisor & Admin Dashboard',
                'Multi-Location Survey Control',
            ];

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'alternates' => $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary_large_image',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        $this->organizationNode($origin, $ogImage, $locale),
                        $this->websiteNode($origin, $locale),
                        [
                            '@type' => 'SoftwareApplication',
                            '@id' => $origin . $prefix . '/#software',
                            'name' => self::BRAND_NAME,
                            'url' => $canonical,
                            'applicationCategory' => 'BusinessApplication',
                            'operatingSystem' => 'Web',
                            'inLanguage' => $locale,
                            'description' => $description,
                            'featureList' => $featureList,
                            'provider' => ['@id' => $origin . $prefix . '/#organization'],
                            'publisher' => ['@id' => $origin . $prefix . '/#organization'],
                        ],
                    ],
                ],
            ],
            'noscript_summary' => $isHi
                ? 'Track My Survey लैंड सर्वेइंग कंपनियों, इंफ्रास्ट्रक्चर सर्वेयर, GIS टीमों और इंजीनियरिंग फर्मों के लिए एक सरल बिजनेस मैनेजमेंट और फील्ड ऑपरेशन सॉफ्टवेयर है।'
                : 'Track My Survey is a simple surveying business management and field operations software built for land survey firms, infrastructure teams, GIS specialists, and engineering companies.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function jobsMeta(Request $request, string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $enPath = '/jobs';
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;
        $hasFacetedFilters = $request->hasAny(['search', 'job_type', 'location', 'per_page'])
            || ((int) $request->query('page', 1) > 1);

        $title = $isHi
            ? 'सर्वे, CAD और फील्ड इंजीनियरिंग जॉब्स | Track My Survey'
            : 'Land Survey, CAD & Field Jobs | Track My Survey Careers';
        $description = $isHi
            ? 'लैंड सर्वेयर, CAD ड्राफ्ट्समैन, ड्राइवर और इंजीनियरिंग की ताज़ा नौकरियां खोजें। जॉब टाइप और लोकेशन के हिसाब से सही मौका चुनें।'
            : 'Find active land surveyor, CAD draftsman, driver, and engineering jobs from hiring firms. Filter openings by job type, role, and location.';

        $jobItems = [];
        try {
            $activeJobs = Job::query()
                ->where('status', 'active')
                ->orderByDesc('created_at')
                ->limit(24)
                ->get(['id', 'title']);

            foreach ($activeJobs as $idx => $job) {
                $jobTitle = trim((string) $job->title);
                if ($jobTitle === '') {
                    continue;
                }
                $jobItems[] = [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'name' => $jobTitle,
                    'url' => $canonical . '?search=' . rawurlencode($jobTitle),
                ];
            }
        } catch (\Throwable) {
            $jobItems = [];
        }

        $webpage = [
            '@type' => 'CollectionPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'isPartOf' => ['@id' => $origin . $prefix . '/#website'],
            'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
            'inLanguage' => $locale,
        ];

        $graph = [$webpage];
        if (!empty($jobItems)) {
            $graph[0]['mainEntity'] = ['@id' => $canonical . '#itemlist'];
            $graph[] = [
                '@type' => 'ItemList',
                '@id' => $canonical . '#itemlist',
                'name' => $isHi ? 'सर्वे और इंजीनियरिंग की सक्रिय नौकरियां' : 'Active Surveying & Engineering Openings',
                'itemListOrder' => 'https://schema.org/ItemListOrderDescending',
                'numberOfItems' => count($jobItems),
                'itemListElement' => $jobItems,
            ];
        }
        $graph[] = $this->breadcrumbNode($origin, $canonical, $isHi ? 'जॉब्स देखें' : 'Browse Jobs', $locale);

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => $hasFacetedFilters ? 'noindex, follow' : 'index, follow',
            'canonical' => $canonical,
            'alternates' => $hasFacetedFilters ? [] : $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary_large_image',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [['@context' => 'https://schema.org', '@graph' => $graph]],
            'noscript_summary' => $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function companiesMeta(string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $enPath = '/companies';
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;

        $title = $isHi
            ? 'हायरिंग करने वाली सर्वे और इंजीनियरिंग कंपनियां | Track My Survey'
            : 'Surveying & Engineering Companies | Track My Survey';
        $description = $isHi
            ? 'Track My Survey पर हायरिंग करने वाली सर्वे और इंजीनियरिंग कंपनियों की लिस्ट देखें। हर कंपनी के खुले पद और सक्रिय नौकरियां सीधे जांचें।'
            : 'See surveying and engineering companies hiring now on Track My Survey. Check open roles for each firm and view their active job openings.';

        $companyItems = [];
        try {
            $companies = Job::query()
                ->whereNotNull('company')
                ->where('company', '!=', '')
                ->where('status', 'active')
                ->selectRaw('company, MAX(company_image) as company_image')
                ->groupBy('company')
                ->orderBy('company')
                ->limit(50)
                ->get();

            foreach ($companies as $idx => $row) {
                $companyName = trim((string) $row->company);
                if ($companyName === '') {
                    continue;
                }
                $org = [
                    '@type' => 'Organization',
                    'name' => $companyName,
                    'url' => $origin . $prefix . '/jobs?search=' . rawurlencode($companyName),
                ];
                if (!empty($row->company_image)) {
                    $img = (string) $row->company_image;
                    $org['logo'] = Str::startsWith($img, ['http://', 'https://'])
                        ? $img
                        : $origin . '/' . ltrim($img, '/');
                }
                $companyItems[] = [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'item' => $org,
                ];
            }
        } catch (\Throwable) {
            $companyItems = [];
        }

        $webpage = [
            '@type' => 'CollectionPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => $title,
            'description' => $description,
            'isPartOf' => ['@id' => $origin . $prefix . '/#website'],
            'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
            'inLanguage' => $locale,
        ];

        $graph = [$webpage];
        if (!empty($companyItems)) {
            $graph[0]['mainEntity'] = ['@id' => $canonical . '#itemlist'];
            $graph[] = [
                '@type' => 'ItemList',
                '@id' => $canonical . '#itemlist',
                'name' => $isHi ? 'Track My Survey पर हायरिंग कंपनियां' : 'Hiring Companies on Track My Survey',
                'numberOfItems' => count($companyItems),
                'itemListElement' => $companyItems,
            ];
        }
        $graph[] = $this->breadcrumbNode($origin, $canonical, $isHi ? 'कंपनियां' : 'Companies', $locale);

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'alternates' => $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary_large_image',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [['@context' => 'https://schema.org', '@graph' => $graph]],
            'noscript_summary' => $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function aboutMeta(string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $enPath = '/about';
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;

        $title = $isHi
            ? 'Track My Survey के बारे में | सर्वे टीमों का आसान प्लेटफॉर्म'
            : 'About Track My Survey | Simple App for Survey Teams';
        $description = $isHi
            ? 'जानें Track My Survey कैसे सर्वे कंपनियों, फील्ड सर्वेयर, ड्राइवर, CAD टीम और एडमिन को लाइव ट्रैकिंग, चेकलिस्ट और बिलिंग से जोड़ता है।'
            : 'See how Track My Survey helps land surveying firms connect office admins, field surveyors, drivers, and CAD teams with live tracking and logs.';

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'alternates' => $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary_large_image',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'AboutPage',
                            '@id' => $canonical . '#webpage',
                            'url' => $canonical,
                            'name' => $title,
                            'description' => $description,
                            'isPartOf' => ['@id' => $origin . $prefix . '/#website'],
                            'about' => ['@id' => $origin . $prefix . '/#organization'],
                            'mainEntity' => ['@id' => $origin . $prefix . '/#organization'],
                            'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
                            'inLanguage' => $locale,
                        ],
                        $this->organizationNode($origin, $ogImage, $locale),
                        $this->breadcrumbNode($origin, $canonical, $isHi ? 'हमारे बारे में' : 'About Us', $locale),
                    ],
                ],
            ],
            'noscript_summary' => $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactMeta(string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $enPath = '/contact';
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;

        $title = $isHi
            ? 'संपर्क करें और फ्री डेमो बुक करें | Track My Survey'
            : 'Contact Track My Survey | Free Demo & Team Support';
        $description = $isHi
            ? 'फ्री डेमो, टीम सेटअप या किसी भी सवाल के लिए support@trackmysurvey.com पर संपर्क करें। हमारी टीम एक कार्यदिवस में जवाब देती है।'
            : 'Contact support@trackmysurvey.com for a free demo, quick team setup, or workflow help. Our support team replies within one business day.';

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'alternates' => $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary_large_image',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'ContactPage',
                            '@id' => $canonical . '#webpage',
                            'url' => $canonical,
                            'name' => $title,
                            'description' => $description,
                            'isPartOf' => ['@id' => $origin . $prefix . '/#website'],
                            'mainEntity' => ['@id' => $origin . $prefix . '/#organization'],
                            'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
                            'inLanguage' => $locale,
                        ],
                        $this->organizationNode($origin, $ogImage, $locale),
                        $this->breadcrumbNode($origin, $canonical, $isHi ? 'संपर्क करें' : 'Contact Us', $locale),
                    ],
                ],
            ],
            'noscript_summary' => $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function legalMeta(string $settingKey, string $origin, string $ogImage, string $locale, string $ogLocale, string $ogLocaleAlternate): array
    {
        $isHi = $locale === 'hi';
        $isTerms = $settingKey === LegalPageService::TERMS_AND_CONDITIONS;
        $slug = $isTerms ? 'terms-and-conditions' : 'privacy-policy';
        $enPath = '/' . $slug;
        $prefix = $isHi ? '/hi' : '';
        $canonical = $origin . $prefix . $enPath;

        if ($isTerms) {
            $title = $isHi
                ? 'नियम और शर्तें — वेब और ऐप उपयोग | Track My Survey'
                : 'Terms & Conditions — Platform & App Use | Track My Survey';
            $description = $isHi
                ? 'Track My Survey वेब पोर्टल, मोबाइल फील्ड रिपोर्टिंग, हाजिरी लॉग और कंपनी प्रोजेक्ट वर्कस्पेस के उपयोग से जुड़े सरल नियम पढ़ें।'
                : 'Read the simple rules for using Track My Survey web portals, mobile field reporting, attendance logs, and company project workspaces.';
            $defaultName = $isHi ? 'नियम और शर्तें' : 'Terms & Conditions';
        } else {
            $title = $isHi
                ? 'प्राइवेसी पॉलिसी | लोकेशन और डेटा सुरक्षा — Track My Survey'
                : 'Privacy Policy | Location & App Data — Track My Survey';
            $description = $isHi
                ? 'जानें Track My Survey वेब और मोबाइल ऐप में GPS लोकेशन, हाजिरी चेक-इन, साइट फोटो और प्रोजेक्ट रिकॉर्ड को कैसे सुरक्षित रखता है।'
                : 'Read how Track My Survey handles GPS location, attendance check-ins, site photos, and project records safely across web and mobile apps.';
            $defaultName = $isHi ? 'प्राइवेसी पॉलिसी' : 'Privacy Policy';
        }

        $pageData = null;
        try {
            $pageData = $this->legalPageService->getPage($settingKey);
        } catch (\Throwable) {
            $pageData = null;
        }

        $pageName = $isHi ? $defaultName : ($pageData['title'] ?? $defaultName);

        $webpage = [
            '@type' => 'WebPage',
            '@id' => $canonical . '#webpage',
            'url' => $canonical,
            'name' => $pageName,
            'description' => $description,
            'isPartOf' => ['@id' => $origin . $prefix . '/#website'],
            'publisher' => ['@id' => $origin . $prefix . '/#organization'],
            'breadcrumb' => ['@id' => $canonical . '#breadcrumb'],
            'inLanguage' => $locale,
        ];

        if (!empty($pageData['last_updated'])) {
            try {
                $webpage['dateModified'] = Carbon::parse((string) $pageData['last_updated'], 'UTC')->toAtomString();
            } catch (\Throwable) {
                // Skip invalid dateModified rather than emitting malformed ISO-8601.
            }
        }

        return [
            'locale' => $locale,
            'title' => $title,
            'description' => $description,
            'robots' => 'index, follow',
            'canonical' => $canonical,
            'alternates' => $this->buildAlternates($origin, $enPath),
            'og_locale' => $ogLocale,
            'og_locale_alternate' => $ogLocaleAlternate,
            'og_type' => 'website',
            'og_image' => $ogImage,
            'twitter_card' => 'summary',
            'site_name' => self::BRAND_NAME,
            'origin' => $origin,
            'schemas' => [
                [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        $webpage,
                        $this->breadcrumbNode($origin, $canonical, $pageName, $locale),
                    ],
                ],
            ],
            'noscript_summary' => $isHi ? $description : ($pageData['content_text'] ?? $description),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function organizationNode(string $origin, string $ogImage, string $locale): array
    {
        $isHi = $locale === 'hi';
        $prefix = $isHi ? '/hi' : '';

        return [
            '@type' => 'Organization',
            '@id' => $origin . $prefix . '/#organization',
            'name' => self::BRAND_NAME,
            'alternateName' => self::BRAND_ALT_NAME,
            'url' => $origin . $prefix . '/homepage',
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $ogImage,
            ],
            'slogan' => $isHi
                ? 'हर प्रोजेक्ट. हर टीम. हर फील्ड काम. एक जगह जुड़ा हुआ।'
                : 'Every Project. Every Team. Every Field Operation. Connected.',
            'description' => $isHi
                ? 'Track My Survey लैंड सर्वेइंग कंपनियों, इंफ्रास्ट्रक्चर सर्वेयर और इंजीनियरिंग फर्मों के लिए बना एक आसान बिजनेस मैनेजमेंट सॉफ्टवेयर है।'
                : 'Track My Survey is a simple business management platform built for land surveying companies, infrastructure surveyors, and engineering firms.',
            'email' => self::SUPPORT_EMAIL,
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'email' => self::SUPPORT_EMAIL,
                'url' => $origin . $prefix . '/contact',
                'availableLanguage' => ['en', 'hi'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function websiteNode(string $origin, string $locale): array
    {
        $isHi = $locale === 'hi';
        $prefix = $isHi ? '/hi' : '';

        return [
            '@type' => 'WebSite',
            '@id' => $origin . $prefix . '/#website',
            'url' => $origin . $prefix . '/homepage',
            'name' => self::BRAND_NAME,
            'description' => $isHi
                ? 'सर्वे बिजनेस मैनेजमेंट और फील्ड काम का आसान सॉफ्टवेयर'
                : 'Simple Surveying Business Management & Field Operations Software',
            'publisher' => ['@id' => $origin . $prefix . '/#organization'],
            'inLanguage' => $locale,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function breadcrumbNode(string $origin, string $canonical, string $pageLabel, string $locale): array
    {
        $isHi = $locale === 'hi';
        $prefix = $isHi ? '/hi' : '';

        return [
            '@type' => 'BreadcrumbList',
            '@id' => $canonical . '#breadcrumb',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => $isHi ? 'होम' : 'Home',
                    'item' => $origin . $prefix . '/homepage',
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $pageLabel,
                    'item' => $canonical,
                ],
            ],
        ];
    }
}
