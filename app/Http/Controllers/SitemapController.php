<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\SystemSetting;
use App\Services\LegalPageService;
use App\Services\SeoMetadataService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Serves the dynamic bilingual (English & Hindi) XML sitemap containing all 14
 * canonical HTTP 200 public URLs with xhtml:link hreflang alternates and real
 * lastmod timestamps.
 */
class SitemapController extends Controller
{
    public function index(Request $request, SeoMetadataService $seoService): Response
    {
        $origin = $seoService->resolveOrigin($request);
        $cacheKey = 'seo:sitemap:xml:v2:' . md5($origin);

        $xml = Cache::remember($cacheKey, 3600, function () use ($origin) {
            return $this->buildXml($origin);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
        ]);
    }

    private function buildXml(string $origin): string
    {
        $latestJobAt = null;
        try {
            $maxJobTimestamp = Job::where('status', 'active')->max('updated_at');
            if ($maxJobTimestamp) {
                $latestJobAt = Carbon::parse($maxJobTimestamp)->toAtomString();
            }
        } catch (\Throwable) {
            $latestJobAt = null;
        }

        $privacyLastMod = $this->settingLastMod(LegalPageService::PRIVACY_POLICY, '2026-08-01T00:00:00+00:00');
        $termsLastMod = $this->settingLastMod(LegalPageService::TERMS_AND_CONDITIONS, '2026-08-01T00:00:00+00:00');

        $pages = [
            [
                'path' => '/homepage',
                'lastmod' => $this->fileLastMod(resource_path('js/Pages/Homepage.jsx')),
            ],
            [
                'path' => '/jobs',
                'lastmod' => $latestJobAt ?? $this->fileLastMod(resource_path('js/Pages/Public/JobListings.jsx')),
            ],
            [
                'path' => '/companies',
                'lastmod' => $latestJobAt ?? $this->fileLastMod(resource_path('js/Pages/Public/Companies.jsx')),
            ],
            [
                'path' => '/about',
                'lastmod' => $this->fileLastMod(resource_path('js/Pages/Public/About.jsx')),
            ],
            [
                'path' => '/contact',
                'lastmod' => $this->fileLastMod(resource_path('js/Pages/Public/Contact.jsx')),
            ],
            [
                'path' => '/privacy-policy',
                'lastmod' => $privacyLastMod,
            ],
            [
                'path' => '/terms-and-conditions',
                'lastmod' => $termsLastMod,
            ],
        ];

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
        ];

        foreach ($pages as $entry) {
            $enUrl = $origin . $entry['path'];
            $hiUrl = $origin . '/hi' . $entry['path'];

            foreach ([$enUrl, $hiUrl] as $loc) {
                $lines[] = '  <url>';
                $lines[] = '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>';
                $lines[] = '    <xhtml:link rel="alternate" hreflang="en" href="' . htmlspecialchars($enUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" />';
                $lines[] = '    <xhtml:link rel="alternate" hreflang="hi" href="' . htmlspecialchars($hiUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" />';
                $lines[] = '    <xhtml:link rel="alternate" hreflang="x-default" href="' . htmlspecialchars($enUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" />';
                if (!empty($entry['lastmod'])) {
                    $lines[] = '    <lastmod>' . htmlspecialchars($entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
                }
                $lines[] = '  </url>';
            }
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }

    private function settingLastMod(string $key, string $fallback): string
    {
        try {
            $updated = SystemSetting::where('name', $key)->value('updated_at');
            if ($updated) {
                return Carbon::parse($updated, 'UTC')->toAtomString();
            }
        } catch (\Throwable) {
            // Fall back cleanly when settings table is unavailable.
        }

        return $fallback;
    }

    private function fileLastMod(string $path): ?string
    {
        if (is_file($path)) {
            $mtime = @filemtime($path);
            if ($mtime !== false) {
                return Carbon::createFromTimestampUTC($mtime)->toAtomString();
            }
        }

        return null;
    }
}
