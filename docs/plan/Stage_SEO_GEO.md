# Stage SEO/GEO: доработки по итогам аудита

Аудит от 2026-12-01: шаблоны `site/templates/website/`, robots/sitemap, JSON-LD,
Traefik-конфиг и живой ответ `https://vashfindir.ru`. Код не менялся.

## Цель

Усилить видимость сайта в поисковой выдаче (Яндекс, Google) и в ответах
генеративных систем (YandexGPT/Алиса, ChatGPT, Perplexity, Claude) — GEO.

## Что уже хорошо

- Уникальные title/description/canonical на страницах, один H1.
- www → apex и trailing slash — 301.
- sitemap.xml генерируется автоматически (статьи, кейсы).
- JSON-LD: `BlogPosting` + `BreadcrumbList` у статей, `Service` + `FAQPage` у главной и двух услуг.
- Служебные страницы (`/privacy`, `/consent`, ошибки, результат заявки, поиск docs) — `noindex`.
- Серверный рендеринг Twig: краулеры, включая AI-ботов, получают полный текст.

## P0 — исправить сразу

1. **`/partners` — заглушка в индексе и sitemap.** Страница содержит только «Раздел в разработке»
   (`site/templates/website/pages/marketing/partners.html.twig`). Наполнить или поставить `noindex`
   и убрать `app_partners_index` из `STATIC_ROUTES` (`site/src/Website/Controller/SitemapController.php`).
2. **Расхождение Telegram.** `sameAs` в JSON-LD организации — `https://t.me/vashfindir_ru`
   (`site/templates/website/layouts/base.html.twig`), в футере — `https://t.me/vashfindir`.
   Оставить один действующий адрес.
3. **http → https отдаёт 302, а не 301.** В `docker-compose.prod.yml` у middleware
   `vf-new-https-redirect` нет `redirectscheme.permanent=true`. **Production Gate.**
4. **«Все услуги и цены» без цен.** Ни на `/services`, ни на страницах услуг нет цифр.
   Либо вилка «от N ₽/мес» в тексте и `Offer`/`priceSpecification` в JSON-LD, либо переименовать пункт меню.
   Решение владельца.

## P1 — заметный прирост

5. **`/llms.txt`** (сейчас 404): описание компании, услуги, аудитория, ключевые статьи и кейсы,
   ссылка на `docs.vashfindir.ru`. Реализовать по аналогии с `RobotsController`.
6. **Авторство и экспертность (E-E-A-T).** Сейчас `author` статьи — организация
   (`site/src/Publication/Query/PublicPost/PostStructuredData.php`), в тексте «Редакция Ваш Финдир».
   Добавить автора в `Post` (миграция), подпись в статье и `Person` с `jobTitle`, `worksFor`, `knowsAbout`.
   Перед публикацией подтвердить письменное согласие сотрудников (LEGAL_RULES §11).
7. **Расширить `Organization`.** Реквизиты уже публичны на `/about`: `legalName`, `taxID`,
   `address` (`PostalAddress`), `foundingDate: 2015`, `contactPoint`, `founder`, `areaServed`;
   рассмотреть тип `ProfessionalService`.
8. **JSON-LD кейсов.** У `case_show.html.twig` разметки нет: `Article`/`CreativeWork` с датами
   и `BreadcrumbList` (крошки на странице уже есть).
9. **`BreadcrumbList` на всех внутренних страницах** (услуги, `/about`, `/cases`, `/gazeta`) —
   генерировать из тех же `crumbs`, что и в `page-header`, одним компонентом.
10. **Description и тексты.**
    - `/about`: «Финансовый навигатор для e-commerce бизнеса.» — короткий и не отражает аудиторию
      (строительство, торговля, IT и др.).
    - `/partners`: «Сотрудничество для сервисов и экспертов.»
    - `/services`: «…для селлеров маркетплейсов» — расходится с аудиторией; нет вводного текста и FAQ.
    - Дефолтный description в `base.html.twig` — про «селлеров маркетплейсов».

## P2 — системно для GEO

11. **Абзацы-определения** в начале статей и услуг: 1–2 предложения с прямым ответом
    («что такое финдир на аутсорсе / ДДС / ОПиУ и кому это нужно»); таблицы сравнения
    «штатный финдир vs аутсорс vs бухгалтер».
12. **Цифры с источником и датой** (как «230+ компаний, по данным на 1 октября 2026»).
    Метрику «23,5%» не выводить до появления источника.
13. **Контент «Газеты»** (5 статей): кластеры под коммерческие запросы — «стоимость финдира на аутсорсе»,
    «платёжный календарь пример», «управленческий учёт для строительной компании»; перелинковка
    со страницами услуг и кейсов.
14. **Отраслевые посадочные** («Финдир для строительства / торговли / маркетплейсов») с кейсами и FAQ.
15. **`FAQPage`** на `/services`, `/about` и в статьях (основная польза — GEO; FAQ-сниппеты в выдаче ограничены).

## P3 — техника и мелочи

16. **Кеширование.** Анонимная главная отдаёт `Cache-Control: no-cache, private`; добавить публичный
    кеш на несколько минут (AGENTS.md: cache-friendly GET). Затрагивает production-поведение.
17. **Sitemap:** `lastmod` для статичных страниц; проверить, что `docs.vashfindir.ru` добавлен
    в Яндекс.Вебмастер и Search Console отдельным сайтом.
18. **robots.txt:** явно разрешить `YandexGPT`, `GPTBot`, `PerplexityBot`, `ClaudeBot`;
    закрыть `/lead`, `/search` и админку от обхода.
19. **`og:image`** для кейсов и услуг (сейчас общий, кроме статей).
20. **Транслитерация slug.** Встречаются разные схемы (`finansovyy-…` и `…ostatkah`).
    Существующие URL не менять; для новых закрепить одно правило в `PostSlugger`.

## Ограничения аудита

- Не смотрели данные Яндекс.Вебмастера и Search Console (позиции, индексация, ошибки).
- Не измеряли Core Web Vitals.

## Порядок работ и проверки

- Без миграций и Production Gate: P0 п.1–2, P1 п.5, 7–9 — можно начинать сразу.
- Требуют решения владельца: п.3 (Production Gate), п.4 (цены), п.6 (согласие сотрудников), п.16.
- Проверки по SITE_RULES.md: `make website-assets`, `make assets-check`, `make ci`; валидация JSON-LD
  (Schema.org Validator / Яндекс Валидатор микроразметки); функциональные тесты на `/llms.txt`,
  `/robots.txt`, `/sitemap.xml` и meta изменённых страниц.
