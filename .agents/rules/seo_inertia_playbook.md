# CadMax / TrackMySurvey SEO Page & Content Rule

When creating or updating public routes, marketing pages, or content in this Laravel + Inertia/React workspace (`resources/js/Pages/Homepage.jsx`, `Welcome.jsx`, `resources/js/Pages/Public/*`, `resources/views/app.blade.php`, `routes/web.php`, `public/robots.txt`), apply the **`seo-build-page`** playbook:

- **Inertia Metadata**: Every public page must set `<Head>` with a unique `<title>` (50–60 chars), `<meta head-key="description" name="description" ... />` (140–160 chars), `<link head-key="canonical" rel="canonical" ... />`, and Open Graph / Twitter meta tags.
- **Server-Side Fallback & SSR**: Because Inertia runs CSR unless SSR is enabled, verify fallback meta tags in `resources/views/app.blade.php` and flag SSR readiness when indexing dynamic public pages (such as job listings or public company profiles).
- **Private App Routes**: Keep `Admin/*`, `SuperAdmin/*`, `Member/*`, `CallingTeam/*`, `Auth/*`, and `Profile/*` out of `sitemap.xml` and marked `noindex, nofollow` where exposed.
- **Structured Data**: Embed valid Schema.org JSON-LD (`Organization`, `WebSite`, `SoftwareApplication`, `JobPosting` where eligible) matching visible page content only; never use `HowTo` or placeholder strings.
- **Core Web Vitals & Media**: Use explicit image dimensions, descriptive `alt` text on content photos, `alt=""` on icons, and avoid main-thread bloat from heavy GSAP/Framer animations on LCP elements (measure **INP**, never FID).
