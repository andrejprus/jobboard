# JobBoard. Критерии приёмки модернизации

Scope: Рабочие интерфейсы платформы, соискателя и работодателя, публичный сайт, общая библиотека интерфейса, совместимые API, автономные проверки и операционная документация. Команды запускаются из корня проекта в PHP 8.6 и Node из README. Тестовые данные генерируются отдельно. Рабочая SQLite проверяется на месте. Автоматические задания резервного копирования выключены.

## Воспроизводимые проверки

- [x] G1: PHPUnit подтверждает серверную валидацию, переходы, контракты и изоляцию компаний
  CHECK: php vendor/bin/phpunit
  EXPECT: /"result":"passed"|OK \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=dc1b237505ddec84dbece80c59faf47ebb2cb80d227b8302b8c972dfd2916344; exit=0; EXPECT=matched; output-sha256=221c28a972060cb20b6d232a5382d3ed904e0556afbf85da478cb74d2b32d527; output-bytes=101; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=dca277a3cb4a/67 entries

- [x] G2: Vitest подтверждает компоненты, локализацию, состояние и рабочие сценарии Vue
  CHECK: npm test -- --reporter=dot
  EXPECT: Test Files
  EVIDENCE: automatic-evidence=v1; definition-sha256=0d1f24c8279b37b4818e88d8f9e361dbc8e83ef0b60471569b1affa9a2f8bfec; exit=0; EXPECT=matched; output-sha256=8a6016cffedba5f866b695ee2c04da8365f403c50666a68c5313cf9ef220e9c4; output-bytes=1280; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

- [x] G3: Vite собирает frontend и локальный шрифт по производственной конфигурации
  CHECK: npm run build
  EXPECT: built in
  EVIDENCE: automatic-evidence=v1; definition-sha256=46d72eccd628b28a4b0e974e69890ad856bb5d28a16876531804fc540a571513; exit=0; EXPECT=matched; output-sha256=437f2949bfa90b772154427c393fca1c882de7db145ac66cde0132b4d6c36836; output-bytes=10839; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

- [x] G4: Анализ защищает границы API и frontend, а основные рабочие зоны загружаются лениво
  CHECK: npm run check:architecture
  EXPECT: ARCHITECTURE VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=a6ef8a50febdbced7d74628c2a0695d0a564eed729b24453e91c2ed287354719; exit=0; EXPECT=matched; output-sha256=057b1c73cd3ddf91e177741757f3de07b9c6074dda74307f216abe2b2d52cb39; output-bytes=363; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

- [x] G5: Сквозные сценарии Chromium и axe проходят на новой тестовой базе
  CHECK: npm run test:e2e -- --reporter=line
  EXPECT: passed
  EVIDENCE: automatic-evidence=v1; definition-sha256=c5902bc891b8938df1ace1a51d8d8aee962203a099ff372a99263d95f3f2d76b; exit=0; EXPECT=matched; output-sha256=db46efa1717aa165b0dae7e1cde08028463cb8c8e341d0cfa7398e3656b49a11; output-bytes=2711; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

- [x] G6: Storybook собирается на Vue и Vite и содержит исполняемые истории и страницы документации
  CHECK: npm run build-storybook && node tools/testing/check-storybook.mjs
  EXPECT: STORYBOOK VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=43ec7130196019fc2e5310b502fd51091db1bc70844321170d37faec5904697d; exit=0; EXPECT=matched; output-sha256=3e29072b54fe54224e868b25c4ecea55497fdef8211e0407e918afdf921642de; output-bytes=10463; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

- [x] G7: Chromium сравнивает интерфейс с проверенными эталонами без изменения PNG
  CHECK: npm run test:visual -- --reporter=line && echo VISUAL COMPARISONS VERIFIED
  EXPECT: VISUAL COMPARISONS VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=cef88b45274e3268de43a3734d4e259d6037efbe80f81aa52cdd566c5458b986; exit=0; EXPECT=matched; output-sha256=c14b367814aa33626c3ce0f37abb27835dfeb2336c166b640dfd3aa2e2557f0a; output-bytes=1290; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=dca277a3cb4a/67 entries

- [x] G8: Цветовые пары соответствуют своим ролям и порогам WCAG 2.2 AA
  CHECK: node .unlazy/jobboard-ui-docs/verify-design.mjs
  EXPECT: DESIGN TOKENS VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=5865cb812c390db640fbdf271df3ce665c2edaf332eb71c42d92de2a1e1477bc; exit=0; EXPECT=matched; output-sha256=520bc13dc5f1352ba99c0894805ded920fedf817cea9730826d1aa7235f1eb68; output-bytes=127; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

## Проверки результата

- [x] G9: Публичная зона, вход, три самостоятельных кабинета и ошибки имеют отдельные layouts. Полномочия проверяются сервером
  EVIDENCE: Проверены шесть layouts в Chromium на 390 и 1440 px, переходы трёх ролей и серверные тесты на раздельные формы API, чужую компанию и защищённые документы. Детали в docs/cabinets/register.md.

- [x] G10: Интерфейс убирает пользовательские поля и подписи часового пояса. Сохранённое время собеседования остаётся корректным
  EVIDENCE: Поля и примеры удалены из профиля, настроек, географического справочника, календарей, чата и Storybook. Действия работодателя и соискателя проверены в Chromium, создание и перенос с разными смещениями подтверждены PHPUnit. Правило сохранено в AGENTS.md.

- [x] G11: Старые CV перенесены в приватное хранилище, рабочие записи сохранены
  EVIDENCE: Перенесены четыре существующих документа. Старый статический URL вернул 403. В локальной базе проверены quick_check, foreign_key_check и исходное количество пользователей, компаний, вакансий, откликов и сообщений. Тестовые документы создавались отдельно.

- [x] G12: Производительность измерена на одном наборе данных до и после
  EVIDENCE: docs/perf/results-before.json, docs/perf/results-modernization.json и docs/perf/results-modernization-v1.json. Сверены идентификатор набора, число SQL-запросов, повторения, HTTP-коды, время и объёмы ответов. Три ожидаемых изменения legacy-статусов перечислены в итоговом отчёте.

- [ ] G13: Все обязательные сценарии каждого кабинета реализованы и проверены
  EVIDENCE: Согласование и ответ на текстовый оффер реализованы. Открыты шаблоны документов, часть расширенного поиска, некоторые автоматические уведомления и жизненный цикл приватных данных. Детали и причины в docs/cabinets/register.md.

- [ ] G14: Все API и legacy-сценарии приведены к утверждённым контрактам, стилю, локализации и бюджетам
  EVIDENCE: Точные исключения статического анализа, покрытие исполняемых схем и замеры перечислены в итоговом отчёте. Замеры выбирают конкретные сценарии и окружение.

- [ ] G15: Условия production и полноценное восстановление проверены в целевой среде
  EVIDENCE: Операционные руководства обновлены. По правилу проекта копии и снимки данных запрещены, автоматические задания отключены. Проверка целевой среды и восстановления из резервной копии отсутствует.

## Проверки последующего аудита

- [x] G16: Кабинеты поддерживают отдельное текстовое предложение с согласованием и ответом
  EVIDENCE: Проверены создание и правки черновика, отправка согласованной версии, изоляция, истечение срока, отзыв, ответ, уведомление и приватная выгрузка. Принятие подтверждено в Chromium и axe на 390 px.

- [x] G17: Публичный профиль компании ограничивает выдачу вакансий, поиск использует текущие предпочтения
  EVIDENCE: Страница и URL проверены в Chromium, объём ответа упал до 15 378 байт. Актуальные и старые предпочтения, нейтральность неизвестного значения, приватность и отсутствие запросов на каждого кандидата подтверждены тестами и браузерным сценарием.

- [x] G18: Подтверждённые дефекты текущего аудита исправлены и охвачены регрессиями
  EVIDENCE: Проверены гонки чтения, фильтр одного отклика, индекс истории, страницы подбора, потоковый экспорт, метаданные вакансий, переносимость скриптов и защищённые документы. Пройдены локальные серверные, клиентские и браузерные проверки. Открытые области перечислены в docs/reports/repository-audit.md.

- [x] G19: Основные операции проходят в режиме виртуального хостинга на новых фикстурах
  EVIDENCE: Playwright и axe прошли на PHP с готовой сборкой Vite, SQLite для сессий и кеша, синхронной очередью и кешированными маршрутами. Отдельно проверены Composer, кеши Artisan, граница хранения кадрового резерва и его ручная очистка. Требования целевой площадки перечислены в docs/deployment.md.

- [x] G20: Модули владеют операциями API v1 и предоставляют совместимый интерфейс браузерным и отдельным клиентам
  EVIDENCE: Сверены сигнатуры действующих API. Архитектурная проверка отклоняет незаявленные зависимости и циклы. Настоящие запросы HTTP на фикстуре подтвердили выдачу токена, чтение своего аккаунта, доступ к откликам, запрет чужого кабинета и отзыв. PHP, Vue и Chromium с кешированными маршрутами прошли проверки. Подробности в docs/modules/catalog.md и docs/api.md.

- [x] G21: Серверные классы сгруппированы по назначению и модулю с сохранением совместимости данных и маршрутов
  EVIDENCE: Проверены старые ключи жалоб, аудита и токенов, фабрики и обнаружение политик. Совпали сигнатуры маршрутов с учётом новых пространств имён. Прошли PHPUnit, PHPStan, проверка границ, аудит маршрутов и браузерные сценарии с кешем маршрутов.

[Реестр](docs/cabinets/register.md) · [Результаты модернизации](docs/reports/ultimate-modernization-report.md) · [Тестирование](docs/testing.md)

## Границы HTTP-слоя

Команда архитектурной проверки контролирует прямые операции SQL, хранилища и уведомлений в контроллерах и использование транспорта HTTP в Actions. Делегированные выборки проверяются по списку источников API, а ранее согласованные исключения хранятся по точным выражениям. [Описание проверок](docs/testing.md#команды) · [Контракт слоя](docs/backend.md#контроллеры-и-предметные-операции)

## Самостоятельные предметные действия

`IndividualActionsTest` проверяет наличие одной типизированной точки входа у каждого обязательного действия. PHPUnit проверяет дубликаты, откат, устаревшие состояния и изоляцию. Для повторов с записью в SQLite используется отдельная файловая фикстура и параллельные PHP-процессы. [Команды и охват](docs/testing.md#команды)

## Полная граница HTTP-валидации

Контроллеры и ресурсы получают проверенные параметры, пагинацию и контекст компании. Методы записи имеют схемы операций. Актуальные права и условия записи проверяются в предметной транзакции. Неподдерживаемые параметры и границы идентификаторов проверяются через HTTP на новых фикстурах. [Граница ввода](docs/validation.md) · [Регрессии](tests/Feature/HttpValidation) · [Результаты](docs/reports/ultimate-modernization-report.md#полная-граница-http-валидации)
