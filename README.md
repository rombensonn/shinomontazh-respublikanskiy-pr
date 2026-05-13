# Лендинг «Шиномонтаж»

Одностраничный сайт для локального шиномонтажа на HTML, CSS, Vanilla JS и PHP 8.1+. Проект рассчитан на обычный PHP-хостинг: REG.RU, Timeweb, Beget и похожие площадки.

## Структура файлов

```text
/
├── index.html
├── privacy-policy.html
├── personal-data-consent.html
├── robots.txt
├── sitemap.xml
├── favicon.svg
├── README.md
├── assets/
│   ├── css/
│   │   └── style.css
│   ├── js/
│   │   └── main.js
│   └── img/
│       ├── hero-workshop.webp
│       ├── wheel-repair-detail.webp
│       ├── service-bay.webp
│       ├── route-contact.webp
│       ├── final-booking.webp
│       ├── hero-wheel.svg
│       └── map-placeholder.svg
└── backend/
    ├── config.php
    ├── send-lead.php
    ├── leads.csv
    └── logs/
        └── .gitkeep
```

## Что уже реализовано

- Адаптивный mobile-first лендинг с sticky CTA для телефона.
- Реальные данные из задания: название, рейтинг 4,7, 51 оценка, 34 отзыва, телефоны, цены от 1800 ₽ и нормочас от 700 ₽.
- Осторожные формулировки по режиму работы и очередям.
- Формы с двумя отдельными обязательными чекбоксами согласий.
- JS-маска телефона, валидация, UTM-сохранение, disabled/loading/success/error состояния.
- PHP-обработчик `/backend/send-lead.php`.
- CSRF double-submit token, honeypot, rate-limit по IP.
- Сохранение заявок в `/backend/leads.csv`.
- Отправка на email через `mail()`.
- Опциональная отправка в Telegram Bot API.
- Опциональный webhook для будущего подключения AmoCRM.
- SEO: title, description, Open Graph, JSON-LD LocalBusiness/AutoRepair, robots.txt, sitemap.xml.
- Фото-основанный визуальный стиль: локальные WebP-ассеты для hero, услуг, доверия, контактов и финальной формы записи.
- Адрес на сайте: Республиканский пр., 35, Ярославль.

## Плейсхолдеры, которые требуют ручного заполнения

- `[ССЫЛКА НА ЯНДЕКС.КАРТЫ — ДОБАВИТЬ ВРУЧНУЮ]`
- `[АДРЕС САЙТА]`
- `[ПОЛНОЕ НАИМЕНОВАНИЕ ОПЕРАТОРА]`
- `[ИНН]`
- `[ОГРН/ОГРНИП]`
- `[ЮРИДИЧЕСКИЙ АДРЕС]`
- `[EMAIL ДЛЯ ОБРАЩЕНИЙ ПО ПДН]`

## Настройка email

Откройте `backend/config.php` и укажите рабочие адреса:

```php
'lead_email_to' => 'lead@example.com',
'lead_email_from' => 'no-reply@example.com',
```

На некоторых хостингах отправка через `mail()` требует доменный email в поле `lead_email_from`.

## Настройка Telegram

В `backend/config.php` включите Telegram и укажите токен бота и chat id:

```php
'telegram_enabled' => true,
'telegram_bot_token' => '000000000:token',
'telegram_chat_id' => '123456789',
```

Если Telegram не нужен, оставьте `telegram_enabled` равным `false`.

## Подключение AmoCRM позже

В `backend/config.php` есть подготовленные поля:

```php
'amocrm_webhook_enabled' => true,
'amocrm_webhook_url' => 'https://example.com/webhook',
```

Форма отправит JSON с данными заявки на указанный webhook.

## Права на запись

Для работы резервного сохранения заявок PHP должен иметь права на запись в:

```text
backend/leads.csv
backend/logs/
```

Обычно достаточно прав `644` для CSV и `755` для папки `logs`, но требования зависят от хостинга.

## Локальный запуск

В корне проекта можно запустить встроенный сервер PHP:

```bash
php -S localhost:8000
```

После запуска откройте:

```text
http://localhost:8000/
```

## GitHub Pages

Проект можно открыть как статический preview на GitHub Pages. CSS, JS и изображения подключены относительными путями, поэтому страница корректно работает по адресу вида:

```text
https://username.github.io/repository-name/
```

Важно: GitHub Pages не выполняет PHP. Форма на preview-версии покажет интерфейс, но обработчик `backend/send-lead.php` начнет принимать заявки только на PHP-хостинге.

## Размещение на хостинге

1. Загрузите все файлы проекта в корневую папку сайта.
2. Убедитесь, что PHP версии 8.1 или выше.
3. Заполните плейсхолдеры адреса, города, ссылки на Яндекс.Карты, юридических данных и адреса сайта.
4. Настройте `backend/config.php`.
5. Проверьте отправку тестовой заявки.
6. Проверьте, что заявка появилась в `backend/leads.csv`.

## Важное про юридические документы

Страницы `privacy-policy.html` и `personal-data-consent.html` являются технической заготовкой. Перед публикацией их стоит проверить с юристом и заполнить реквизиты оператора персональных данных.
