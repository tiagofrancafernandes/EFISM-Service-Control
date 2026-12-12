# EFISM Service Control: site

Institutional homepage of the product (Nuxt 4, `@nuxtjs/i18n`, Tailwind CSS v4). It presents the features, explains the flow
and sends visitors to the other applications of the ecosystem.

## Structure

- `app/pages/index.vue`: the single page, composed of section components.
- `app/components/`: `SiteHeader`, `HeroSection`, `PillarsStrip`, `FeaturesSection`, `HowItWorksSection`, `AppsSection`,
  `PricingSection`, `FaqSection`, `CtaSection`, `SiteFooter` and small helpers (`LinkButton`, `TicketMock`).
- `app/utils/appLinks.ts`: builds the application links from the runtime config, with development fallbacks.
- `i18n/locales/`: `pt-BR.json` and `en.json` (no hard-coded texts in components).

## Ports and environment variables

Copy `.env.example` to `.env` to override the defaults. Invalid or empty values fall back to the development URL.

| Variable                              | Default                 | Used for                      |
| ------------------------------------- | ----------------------- | ----------------------------- |
| `NUXT_PUBLIC_WEB_URL`                 | `http://localhost:1803` | Service desk, portal, sign in |
| `NUXT_PUBLIC_FAQ_URL`                 | `http://localhost:1805` | FAQ application               |
| `NUXT_PUBLIC_ADMIN_URL`               | `http://localhost:1802` | Admin application             |
| `NUXT_PUBLIC_MOBILE_URL`              | `http://localhost:1804` | Technician app                |
| `NUXT_PUBLIC_API_URL`                 | `http://localhost:1800` | API                           |
| `NUXT_PUBLIC_PLAN_STARTER_PRICE`      | empty ("Talk to us")    | Starter price placeholder     |
| `NUXT_PUBLIC_PLAN_PROFESSIONAL_PRICE` | empty ("Talk to us")    | Professional price            |
| `NUXT_PUBLIC_PLAN_ENTERPRISE_PRICE`   | empty ("Talk to us")    | Enterprise price              |

The site itself runs on port `1801`.

## Commands

```bash
pnpm --filter @saas/site dev     # http://localhost:1801
pnpm --filter @saas/site build   # production build
pnpm --filter @saas/site test    # Vitest + @vue/test-utils (happy-dom)
```
