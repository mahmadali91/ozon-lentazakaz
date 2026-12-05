# API сервиса и подключение к Claude

Ключ создаёт владелец кабинета: **Настройки → API и подключение к Claude** (`/app/settings/api`). Ключ вида `lz_…` показывается один раз,
в базе хранится только его SHA-256. Доступ — **только чтение** данных кабинета. Отозвать ключ можно там же.

## MCP-сервер (Claude)

Адрес: `https://oz.linkoz.ru/mcp/<ключ>` — Model Context Protocol, транспорт Streamable HTTP (на каждый POST — JSON-ответ, без SSE).

- **claude.ai**: Настройки → Коннекторы → «Добавить пользовательский коннектор» → URL = адрес выше, аутентификация «Без входа».
  Или: URL `https://oz.linkoz.ru/mcp`, в «Заголовки запроса» — `Authorization: Bearer <ключ>`.
- **Claude Code**: `claude mcp add --transport http lenta-ozon https://oz.linkoz.ru/mcp/<ключ>`

Поддерживаются `initialize`, `ping`, `tools/list`, `tools/call` (версии протокола 2025-06-18, 2025-03-26, 2024-11-05).

## REST

`GET|POST https://oz.linkoz.ru/api/v1/<инструмент>` — параметры в строке запроса или в JSON-теле.
Ключ: `Authorization: Bearer <ключ>` (или заголовок `X-Api-Key`, или `?key=`). Ответ: `{"ok": true, "data": …}`.
`GET /api/v1` — список инструментов и их параметров.

```
curl -H "Authorization: Bearer lz_…" "https://oz.linkoz.ru/api/v1/finance_summary?period=w4"
```

## Инструменты

| Инструмент | Что возвращает | Параметры |
|---|---|---|
| `account_info` | Кабинет, тариф, магазины Ozon, разделы ключа, ошибки, состояние синхронизации | — |
| `orders_summary` | KPI ленты, топ товаров, график | `period` (today, yesterday, 7d, 30d, custom), `from`, `to`, `store_id`, `scheme` |
| `list_orders` | Отправления с товарами и расчётом прибыли по SKU | то же + `status` (created, delivering, delivered, cancelled, returned), `q`, `limit` ≤ 200 |
| `products` | Товары: цена, себестоимость, тарифы Ozon, остатки, продажи 30 дней | `store_id`, `q`, `limit` ≤ 500 |
| `prices_margin` | Анализ цены и маржи по SKU, цена под целевую маржу | `store_id`, `q`, `scheme` (fbo, fbs), `limit` ≤ 500 |
| `finance_summary` | Выручка, комиссия, логистика, реклама, услуги, к оплате, себестоимость, налоги, прибыль, маржа | `period` (w4, w12, all, ГГГГ-ММ), `from`, `to`, `store_id` |
| `finance_opiu` | ОПИУ по неделям или месяцам | то же + `group` (week, month) |
| `finance_sku` | Прибыль по SKU с ABC-анализом | то же + `sort` (profit, revenue, margin, qty, loss), `limit` |
| `finance_accruals` | Начисления Ozon по названиям и статьям | `period`, `from`, `to`, `store_id` |
| `finance_reports` | Отчёт о реализации по месяцам и сгенерированные отчёты Ozon | `store_id` |
| `finance_posting` | Начисления и реализация по одному отправлению | `posting_number`, `store_id` |
| `ads` | Реклама Ozon Performance API по SKU | `period`, `from`, `to`, `store_id` |
| `sync_status` | Когда обновлялись отправления, товары, цены, финансы; ошибки; журнал | `store_id`, `log_limit` |
| `admin_overview` | Только для администратора: клиенты, магазины, ошибки, платежи | `limit` |

Названия показателей финансов (`revenue`, `commission`, `payout`, `profit`, `margin` …) — в поле `labels` ответа,
статьи услуг Ozon — в `category_labels` (ключи: `commission`, `logistics`, `last_mile`, `returns_processing`, `acquiring`, `ads`,
`fbo_services`, `utilization`, `compensation`, `stars`, `points`, `other_services`, `other_charges`).

## Как считаются деньги

- Основной источник — **начисления Ozon** (`/v1/finance/accrual/by-day`): в них есть и реализация товара, и комиссия, и все услуги.
  Если начисления за период недоступны, сервис берёт отчёт о реализации (`/v2/finance/realization`) и услуги из транзакций.
- Суммы приходят со знаком: расходы отрицательные. «К оплате» = реализация + комиссия + услуги + компенсации + бонусы.
- Чистая прибыль = «К оплате» − себестоимость − налог − НДС − операционные и фиксированные расходы.
- Себестоимость — из раздела «Товары и цены»; налог и НДС — из настроек магазина.
