# JobBoard. Критерии приёмки модернизации

Scope: Рабочие интерфейсы платформы, соискателя и работодателя, публичный сайт, общая библиотека интерфейса, совместимые API, автономные проверки и операционная документация. Для текущих проверок используются PHP 8.5 и Node из README. Исторические результаты сохраняют исходную среду прогона. Тестовые данные генерируются отдельно. Рабочая SQLite проверяется на месте. Автоматические задания резервного копирования выключены.

## Воспроизводимые проверки

### Подсказки и кнопки UI-131 и UI-132 от 14 декабря 2026 года

Выполните `php artisan jobboard:execution:verify --task=UI-131 --quick` и такую же проверку с `--task=UI-132`. Сверьте инвентари, архитектуру, локализацию, типы, стили и сборку. Запустите `JOBBOARD_E2E_SERVER_TIMEOUT_MS=360000 npm run test:e2e -- --isolate --project=chromium --project=android-chrome --project=ios-webkit tests/e2e/autocomplete-buttons.spec.js`. Прогоны по всем языкам проводите на отдельных новых фикстурах, сохраняя защиту API.

- Введите профессию с главной. Проверьте произвольный текст, стрелки, Enter, Escape, Tab, касание, очистку, видимость выбранного пункта и описание пустого списка для программы чтения с экрана.
- Смените язык и фильтры при отложенном ответе. В кабинете работодателя проверьте смену компании. В настройках соискателя выбор подсказки не должен сам менять приватность.
- В редакторе FAQ проверьте выбор категории, свой текст, сохранение и повторное чтение. Первое нажатие Escape при открытом списке оставляет форму открытой.
- Сравните вычисленные цвет, фон и тень кнопки с непрозрачным фоном её контейнера. Проверьте удаление, сохранение, второстепенные действия, ожидание и недоступность, включая узкие экраны и страницы восстановления.
- После выпуска сверьте журнал сайта, отдельную вкладку Android, установленную версию, подпись, доступность пакета и подсказки на рабочем портале.

### Подтверждение действий от 14 декабря 2026 года

Для UI-129 запустите `php artisan jobboard:execution:verify --task=UI-129 --quick`, `npm run check:architecture`, `npm run check:types`, `npm run lint`, `npm test` и `npm run build`. Проверяйте каждую роль на новой изолированной фикстуре. Группа `alert-confirmation` проверяет общие компоненты и окна разных ролей. В полном режиме она дополнительно запускает браузерные сценарии.

- В `contact-page` проверьте языки, ширину 320 пикселей, порядок Tab и Shift+Tab, отмену с клавиатуры и продолжение перехода. Обычная ссылка должна срабатывать сразу, если черновика нет. Для Firefox используйте отдельные страницы для проверки доступного имени через Playwright и для проверки связи с заголовком через DOM и axe. При совместном чтении свойства ariaLabelledByElements разными средами исполнения на одном и том же элементе воспроизводился сбой процесса Firefox под macOS. Сохраняйте проверку имени и полный набор правил axe для подтверждения.
- В `account-deletion`, `account`, `candidate-notifications`, `two-factor` и `offers` проверьте права, цель, отсутствие секретов в тексте окна и получение ответа сервера. Не отправляйте реальные сообщения и не меняйте действующие аккаунты при проверке.
- В `job-form-fields`, `job-management`, `employer`, `interview-calendar` и `admin-settings-workspace` проверьте отмену, конфликт редакций, выбор компании, завершение работы, публикацию и сохранение после перезагрузки. Запускайте `pipeline-views` отдельно от передачи владения компанией. При исчезновении исходной записи проверьте доступность соседней строки. Для отказа в доступе, ошибок ввода и сбоя соединения проверяйте доступ к форме или явному повтору.
- В `candidate-profile-rich-text`, `candidate-professional-records` и `candidate-work-history` проверьте расширение видимости, удаление файлов и защиту заполненных редакторов. Проверяйте повторное чтение и видимость для разрешённой аудитории.

### Сохранность правок и возврат в UI-130 от 14 декабря 2026 года

Запустите `php artisan jobboard:execution:verify --task=UI-130 --quick`, `composer check:restrictions` и проверки интерфейса из UI-129. Используйте изолированные данные для браузерных операций.

- В `chat` проверьте доступность кнопки отправки над навигацией на ширине 320 пикселей. Начните сообщение, попробуйте покинуть раздел и нажмите Escape. Текст и вложения должны остаться в исходном диалоге. В `candidate` проверьте совместное предупреждение для настроек.
- В `offers`, `employer` и `interview-calendar` проверьте заметку, отправку предложения, оценку и редактирование собеседования. Уход после успешного сохранения не должен требовать повторного согласия.
- В `translation-dictionaries` и `translation-workspace` отмените восстановление версии. Убедитесь, что запрос не отправлен. Подтвердите повторно и сверьте черновик с выбранной версией. Через `admin-faq-editor` и `rich-text` проверьте сохранение, права и публикацию.
- На Android откройте меню сразу после холодного запуска. Первое нажатие «Назад» должно закрыть меню и сохранить главную страницу. Без меню на корневой странице управление получает система. В `alert-platform.test.js` проверьте вложенные окна, ожидание записи и независимость обработчиков перезагрузки.
- После публикации сверьте версию и подпись пакета, раздельные вкладки журнала и отмену ухода со страницы обращения без отправки письма. Повторите проверку клавиатуры и axe в настольном и мобильном браузерах.

### Адреса страниц и почта от 14 декабря 2026 года

- AUTH-120 и NOTIFY-121. Проверьте обычные права и доступность карточек при повторной загрузке. Запустите `RegularSessionTest`, `ContactMailTest` и `PublicContactTest` на отдельной SQLite с тестовым транспортом. Проверьте отсутствие отправки при ошибке валидации, сохранение при отказе SMTP и повтор после восстановления.
- UI-122–UI-125. В сценариях `page-addresses`, `verification-result`, `login-roles` и `two-factor` проверьте историю, восстановление сессии после обновления, доступность с клавиатуры и настройку защиты. На ширине 320 пикселей убедитесь, что подпись кнопки входа в кабинет помещается целиком на каждом языке.
- NOTIFY-126. Запустите `php artisan jobboard:execution:verify --task=NOTIFY-126 --quick`. Сверьте HTML и текст, обычную и запасную ссылки, срок, повторное открытие, неподтверждённый и заблокированный аккаунты. В автоматических проверках используйте изолированный транспорт. Реальная отправка требует отдельного запроса владельца.

### Безопасная повторная публикация

Выполните `python3 -B -m unittest discover -s tests/deployment` в окружении с pyftpdlib. Проверьте разделение независимых регистраций, ключей и компаний, запрет подмены ролей, повтор и откат при конфликте. Исправление издателя допускается только поверх подтверждённых на сервере журналов и пакета ожидающей ревизии. Сверьте общие данные и повторный план без изменений.

### Календарь и фильтр профессий от 14 декабря 2026 года

- UI-118. Запустите `php artisan jobboard:execution:verify --task=UI-118 --quick`. На свежей браузерной фикстуре пройдите `calendar-controls`, `interview-calendar` и `changelog`. Проверьте ввод года, границы декабря и января, високосную дату, недоступные дни, клавиатуру, фокус после закрытия, свайп, подтверждение местного времени и фактическую запись собеседования в разных часовых поясах. Проверьте журналы и обновление подписанного приложения поверх предыдущего выпуска.
- JOB-119. Выполните `php artisan jobboard:execution:verify --task=JOB-119 --quick` и `npm run test:e2e -- --project=chromium tests/e2e/profession-duplicates.spec.js`. Проверьте литовский поиск «Advokatas», выбор и сброс группы, смену языка, перезагрузку адреса и выдачу вакансий по всем исходным ключам. Сверьте локализованные имена, состав групп и общее число исходных записей по всем страницам справочника. Для проверки используйте обычную публичную выборку и её вариант с параметром `group_names=1`. При совпадении подписей запрещено удалять исходные профессии или лишать их вакансий.

### Вопросы и ответы, выпуск от 14 декабря 2026 года

- UI-116. Запустите `npm run test:e2e -- --project=chromium tests/e2e/faq-spacing.spec.js tests/e2e/faq-page.spec.js tests/e2e/registration-guide.spec.js` и повторите в WebKit и Firefox. Сравните края заголовков, вопросов и ответов, промежутки между группами, поиском и меню. Проверьте переход на полный список из обеих форм и раскрытие ответов в первом HTML без JavaScript.
- REL-117. Проверьте сохранение отдельных регистраций на сервере и снятие фильтра сравнения при исключении на изолированной базе в `tests/deployment/workspace-publication-test.php`. После публикации сверьте обе вкладки журнала, скачивание актуального APK, повторную сверку файлов, клавиатуру и вид FAQ на рабочей установке.

### Общие компоненты, стили и активация от 14 декабря 2026 года

- UI-108–UI-112 и UI-114–UI-115. Сверьте `npm run check:views`, `npm run check:types`, `npm run check:styles`, `npm run check:components` и `npm run check:visual-coverage`. Проверьте тесты `reka-*.test.js`, `HomeDiscoveryPageTest`, `PublicHomeTest` и `PartnerDiscoveryTest`. В Playwright пройдите `breadcrumbs`, `public-home`, `registration-guide`, `faq-page` и `platform-job-sections`. Сравните равные отступы, ссылки и советы в первом HTML и Vue. Проверьте редактор после сохранения, выбор с клавиатуры, возврат фокуса и режим уменьшенного движения.
- AUTH-113. В изолированной среде запустите `node tools/testing/testing.mjs test --compact tests/Feature/Account/ActivationMailTest.php tests/Feature/Account/AccountWorkflowTest.php tests/Feature/LocalizationDocumentsTest.php`. Проверьте адрес входа, срок ссылки, повторный переход, смену адреса и сбой доставки. На рабочей установке проверяйте подключение и отключение SMTPS без массовой отправки и без вывода секретов.

### Согласование установок от 14 декабря 2026 года

- REL-107. Запустите `python3 -B -m unittest discover -s tests/deployment` с установленной тестовой зависимостью `pyftpdlib`. Убедитесь в сохранении независимых записей и отказе при подмене учётной записи, изменённом файле и конфликте редакций. Проверьте `RegularSessionTest`, `AdminCabinetTest` и `AnalyticsEloquentTest` в изолированном окружении.
- После штатной публикации сравните сводку и фильтры на обеих установках с одинаковыми правами, языком и периодом. Сверьте списки, привязки и результаты повторной публикации без дублей. Показатели инфраструктуры сравниваются отдельно. [Порядок выпуска](README.md#публикация-данных-на-закрытом-портале-14-декабря-2026-года).

### Обычный вход и единые операции от 14 декабря 2026 года

- UI-086–UI-088 и AUDIT-090. Запустите `composer check:restrictions`, проверьте Eloquent, контракты и сохранение на новой тестовой SQLite. Пройдите `onboarding.spec.js` на Chromium и WebKit, сохраните компанию, вернитесь к текущему шагу и проверьте загрузку документа.
- UI-089–UI-096. Проверьте `RegularSessionTest`, `DevelopmentSignInTest` и `login-roles.spec.js`. Убедитесь в отсутствии секретов в общем HTML, отказе при подмене IP и доступности трёх карточек в разрешённой сети. Проверьте обычную сессию и ограничения роли после обновления страницы.
- Сверьте методы API, выдачу без кеширования, запрет индексации закрытой установки и отсутствие внешней почты. Старые cookie не должны предоставлять доступ. Не включайте в отчёт пароли или адреса подключения.

### Кабинет администратора от 14 декабря 2026 года

- UI-082 и UI-083. Проверьте первый HTML, переход между кабинетом и сайтом, открытие карточки пользователя, быстрый просмотр отклика и историю собеседований. На узком экране шапка остаётся доступной при прокрутке карточки. Вход в админку скрывает подвал.
- UI-084 и UI-085. Сверьте таблицу маршрутов в README.md. Проверьте доступ владельца и ограниченной роли, получение данных после записи, подтверждение и отказ при зависимостях. Пройдите выбор стрелкой и с клавиатуры, поиск по названию, Escape, ошибки и отправку значений. Используйте только тестовые объекты.

### Журнал, поля поиска, переходы и Android от 14 декабря 2026 года

- UI-075. Проверьте поисковое поле на главной, в каталоге вакансий, в справочнике мест и внутри страны и региона. Один щелчок открывает список без ввода. Проверьте флаг, следующие страницы, Enter и Esc, в том числе с указателем над стрелкой. Выполните `job-search-hero`, `discovery-navigation` и компонентные проверки форм и навыков.
- UI-076–UI-081. Выполните `InformationPagesTest`, `changelog` и `page-transitions`. Проверьте отдельные источники, порядок вкладок, переход без JavaScript, состав дней и заголовки только на сайте. Сверьте фильтры, счётчики, начало страницы, историю и клавиатуру. Убедитесь в плавном появлении блока после загрузки без движения остальной страницы и в отключении переходов по системной настройке.
- REL-016 и REL-017. Проверьте `tests/deployment/test_auto_release.py`, `test_ftp_release.py`, `test_clean_code.py`, `tests/js/changelog.test.js` и `npm run check:changelog`. Повторная подготовка сохраняет номер и записи. Установите подписанное обновление поверх предыдущего и проверьте оба ярлыка и возврат. Сравните скачанный файл с локальным, проверьте оба журнала и отсутствие файлов для передачи или удаления в повторном плане. Перед отправкой Git проверьте результат локального издателя.

### Каталоги, поиск и выпуск от 14 декабря 2026 года

- Для JOB-061 проверьте `PartnerDiscoveryTest`, `PartnerFiltersTest`, `PartnerLocationsTest` и `JobDiscoveryGeographyTest`. Сопоставьте счётчики и результаты через обычный поиск, включая истечение срока без повторного импорта. Проверьте отсутствие повторных изменений через `jobboard:vacancies:link --dry-run`.
- Для UI-063–UI-074 откройте `jobs-in-europe`, `mobile-app`, страницы ошибки, журнал и справочники с выключенным JavaScript и после запуска Vue. Для страны 51, регионов 39, 696 и 699 и города сравните все географические ссылки и категории под вакансиями. Проверяйте привязку флагов и пиктограмм к первой строке на узких и широких экранах, в том числе при длинных названиях.
- Выполните `npm run check:components`, `npm run check:navigation-actions`, `npm run check:styles`, `npm run check:types`, `npm run check:architecture`, `npm test` и `npm run build`. Браузерные сценарии `discovery-navigation`, `job-category-tree`, `multi-occupation-search`, `app-download`, `changelog`, `pwa` и `platform-quality` запускайте на отдельных фикстурах через `npm run test:e2e`. Сверяйте выбор части и всех подкатегорий, отсутствие технических кодов, работу фильтров и фактическую загрузку APK.
- Для REL-014 и REL-015 сопоставьте скачанный файл с манифестом вне веб-интерфейса. Проверьте подпись, установку и открытие ярлыка. Проверьте сценарий обновления правил Apache через `tests/deployment/test_ftp_release.py`. Сохраняйте отказ при неизвестных правилах. Подтвердите результат чтением страниц рабочего домена и повторной сверкой состава выпуска.

### Выдача вакансий, SSR и общие компоненты от 13 декабря 2026 года

Для UI-059–UI-062 запускайте `npm run check:views`, `npm run check:architecture`, `npm run check:styles`, `npm run check:components`, `npm run check:navigation-actions`, `npm run check:form-controls` и `npm test`. Для серверной части используйте тестовый стенд `node tools/testing/testing.mjs test --compact --no-ansi`. Проверяйте JobTaxonomyFiltersTest, VueViewsTest, ClientValidationRulesTest, InformationPagesTest, ApiCoreContractTest, DatabaseArchitectureTest и профильные тесты SEO, контента и локализации.

- Сравните `browser-vitals` и `public-performance` по [описанию замеров](README.md#реализация-плана-vue-и-scss--ui-059). Для полного каталога включите `JOBBOARD_E2E_LARGE_REGION=1`. При проверке редакционной версии FAQ используйте `JOBBOARD_E2E_VISUAL_ROUTES=1` и соответствующий заголовок. Проверяйте адреса и флаги каждого пункта.
- Для каждой спецификации поднимайте отдельную тестовую базу через `npm run test:e2e -- --project=chromium tests/e2e/job-search-hero.spec.js`, меняя имя файла. Это изолирует регистрацию, изменения в кабинетах и ограничения частоты запросов. Выполните `multi-occupation-search`, `occupation-filter-dialog`, `search-restoration`, `job-search-center`, `jobs-layout-refactor`, `public-home`, `candidate` и `job-detail`. Отдельно запустите проверку всех языков с меткой `@public-locale-sweep`. Для Firefox и WebKit повторите проверку места работы. Для WebKit проверьте переходы и высоту списка. Убедитесь, что после выбора нескольких ветвей на экране 320 × 568 и при уменьшении высоты до 460 пикселей обе кнопки в окне выбора остаются полностью видимыми.
- Для UI-062 запустите `VacancyRefreshTest`, `job-search-hero` и `multi-occupation-search`. Проверьте первый HTML без JavaScript, публичный поиск и кабинет соискателя. Исключите отдельные блоки и ссылки на поиск по заранее заданным странам. Выберите Латвию и Швецию через фильтр, сверяйте страну в адресе, выдачу источника и восстановление после перезагрузки. Смена города на страну должна сохранить профессию и сбросить зависимые параметры места.
- На узком экране проверьте ввод свободного текста, выбор города, смену страны, отмену, очистку и доступность кнопки при открытых подсказках. Сопоставьте URL, запрос, результаты и восстановление выбранных направлений. Для `public-seo`, `page-transitions`, `platform-theme`, `pwa` и `execution-smoke` сверяйте первый HTML, результат после запуска Vue, фокус, системное сокращение движения, принудительные цвета и только светлую палитру. Проверяйте таблицы через `data-table`.
- На рабочем домене ограничьтесь чтением, переходами и поиском. Проверьте APK на чистом эмуляторе и журнал в подвале. Закройте выпуск после повторной сверки файлов на сервере.

### Поддержка, Vue и SCSS от 13 декабря 2026 года

Для UI-056–UI-058 и QA-090 выполните [проверки компонентов и сборки](README.md#как-проверить-изменения). Нужны актуальный реестр серверных и клиентских компонентов, совпадение собранных инструкций с исходниками Vue и проверка стилей документов. Для нового шаблона проверьте экранирование, локализацию, пиктограммы и переходы без JavaScript. Вызовите `VueViewsTest`, `InformationPagesTest` и `LocalizationDocumentsTest` на новой изолированной базе. Убедитесь, что посторонние атрибуты не выходят в HTML и JSON. Сравните основной текст, ссылки, заголовок и язык с результатом после запуска Vue.

Сценарии `contact-page` и `public-help` проверяют переходы, выбор темы, клавиатуру, ошибку и повторную отправку. Проверяйте запись только на тестовых данных. Для форм сверяйте смену запроса до прихода ответа, дозагрузку и закрытие поля в `option-search.test.js`, а выбор значений — в `reference-candidate-forms` и `reference-job-forms`. На сервере проверяйте чтение публичных страниц, приложение и журнал, затем повторно сверяйте состав выпуска.

### Единая шапка, выбор роли, документы и Android от 13 декабря 2026 года

Для UI-052–UI-055 сверяйте первый HTML через `InformationPagesTest`, `PublicPolicyPagesTest` и `PublicHeaderOrderTest`. В браузере проверяйте `registration-guide`, `shared-navigation`, `navigation-shell`, `public-policies`, `policy-pages`, `text-spacing` и `public-help` на изолированных данных. Названия соответствуют сценариям в `tests/e2e`.

- Сравните с `/about` пункты меню, порядок, пиктограммы и видимость контактов на регистрации, обеих формах и в кабинетах. Проверьте адрес возврата, клавиатуру, смену языка, выбранную компанию и права роли.
- Сверьте каждый документ с опубликованной редакцией в первом HTML и после запуска Vue. На узком экране раскройте оглавление, выберите повторяющийся заголовок и проверьте фокус. Проверьте возврат к началу, повтор загрузки, тему обращения и сохранение запоминания языка после перезагрузки.
- Для REL-011–REL-013 проверьте `:app:verifyMobileVersion`, `app-download`, сертификат, обновление поверх предыдущей подписанной версии и системный возврат в Android. После публикации сравните имя, размер и SHA-256 ответа `/mobile-app/download` с манифестом и номером в пакете. Повторная сверка выпуска должна подтвердить отсутствие расхождений.

### Страницы и формы UI-042–UI-051 от 13 декабря 2026 года

Проверяйте структуру шаблонов через `npm run check:components`, расположение точек входа через `npm run check:visual-coverage`, оформление через `npm run check:styles` и `node tools/assets/document-styles.mjs --check`. Сверяйте динамические классы, именованные слоты, возврат фокуса, подписи, смену языка и клавиатуру. У поля и текста ошибки сохраняются связанные идентификаторы. Скрытые подсказки не создают второго объявления об ошибке.

В Chromium запускайте `tests/e2e/form-design.spec.js`, `login-roles.spec.js`, `account.spec.js`, `first-click.spec.js`, `navigation-shell.spec.js`, `vertical-navigation.spec.js` и `changelog.spec.js` через `node tools/testing/run-browser.mjs`. Для проверки ширин по реестру используется `npm run check:visual-routes -- --all-widths`. Измеряйте центр всей подписи, в том числе при переносе. Для входа проверяйте обычный и демонстрационный режим, для восстановления — возврат на исходный адрес, для регистрации — обе роли, выбор места, согласия и отправку на синтетической базе. [Руководство](README.md#компоненты-страниц-и-формы-13-декабря-2026-года).

Для UI-049 проверьте `location-flags.spec.js`, `location-actions.spec.js`, `geography.spec.js`, `admin-geo-autocomplete.spec.js` и `company-management-employer.spec.js`. При выборе и загрузке в поле должны быть видны обычные названия. Пустое необязательное поле допускает сохранение компании, а идентификаторы выбранных записей доходят до сервера.

Для UI-050 и UI-051 выполните `npm test -- resources/js/modules/public/tests`, `node tools/testing/testing.mjs test --compact --no-ansi tests/Feature/Content/PublicRichTextTest.php tests/Feature/Seo/InformationPagesTest.php` и браузерный сценарий `tests/e2e/faq-page.spec.js`. Проверьте переходы с обеих регистраций, тему и поиск в сочетании, порядок Tab, смену языка, показ текста оригинала, переименование темы, редактирование, проверку и публикацию. Проверки с записью проводите на новых локальных данных. На рабочем сервере сверяйте опубликованные страницы без изменения содержимого.

Запускайте сценарии FAQ в Chromium, Firefox и WebKit на отдельных фикстурах. Аудит доступности раскрытого ответа выполняйте в отдельной вкладке. В Firefox на macOS при смене языка после запуска axe воспроизводилось аварийное закрытие вкладки. На той же странице без внедрения сканера переключение языков работало. Для перехода к кнопкам в WebKit на macOS используйте Option+Tab.

### Изоляция зависимостей выпуска

- REL-005. Тест `RevisionExportTest` подтвердил установку зависимостей из HEAD и явно выбранной предыдущей ревизии на новой Git-фикстуре с отличающимися рабочими зависимостями.
- REL-005. Несогласованный lock-файл остановил запуск до обращения к FTPS. Готовая поставка прошла выбор режима без установки npm.
- REL-005. На новой фикстуре с манифестами `b0ad7126` ошибка импорта Tabler воспроизвелась с общими зависимостями. Vite собрал тот же импорт после установки по lock-файлу.

### Вертикальные меню

- [x] VERTICALMENU01: Браузер проверяет левый край и декоративные пиктограммы у пунктов профиля, боковых панелей трёх ролей, редактора вакансии и подвала. Активным остаётся выбранный раздел.
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/vertical-navigation.spec.js
  EXPECT: /\d+ passed \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=14d5e11f0a41067e869ce710e34167dda15bb62d31078ff0cf858e45d9e5e821; exit=0; EXPECT=matched; output-sha256=cffdbf68cef5eea23243f0ff30f4fce34435c3ea01f76673e9800d803f9f118e; output-bytes=884; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] VERTICALMENU02: В действующем локальном кабинете проверены подписи, пиктограммы и переход между разделами профиля на компьютере и телефоне.
  EVIDENCE: Chromium проверил 320, 390 и 1440 px на jobboard.test. На момент прежнего замера пиктограммы оставались у первой строки. С 13 декабря 2026 года действует центрирование по всей подписи из UI-044. Enter открыл раздел образования и перенёс в него отметку текущей страницы.
- [x] VERTICALMENU03: После входа заголовки всех трёх кабинетов используют основной цвет темы, увеличенный шрифт и интервал под заголовком. Свёрнутая панель сохраняет названия для чтения с экрана.
  EVIDENCE: На действующих маршрутах всех ролей измерены 16 px и 8 px до списка. Проверены литовская подпись «Profilis ir kandidatūros», соответствие цвета стандартной теме, размеры свёрнутого меню и доступные имена ссылок.

### Локальные аватары и фотографии компаний

- [x] MEDIAFIX01: Посев изображений заполняет только демонстрационные профили и компании, сохраняет загруженные файлы и повторяется без изменений. Производственное окружение пропускает посев.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Database/DevelopmentMediaTest.php tests/Feature/Avatars/TablerAvatarCatalogTest.php tests/Feature/Icons/TablerCatalogTest.php
  EXPECT: "result":"passed"
  EVIDENCE: automatic-evidence=v1; definition-sha256=f43191362c83a92ab0b755f6a6ef246268d4f003805f3e686d66392ee0115374; exit=0; EXPECT=matched; output-sha256=091aeaf5f6a97bcefe85a4d66e91f54edf64a04e7793e7e708c3f7a6ed694853; output-bytes=96; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] MEDIAFIX02: Аватары, логотипы, обложки и фотографии читаются через действующие маршруты и отображаются в браузере.
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/avatar-media.spec.js tests/e2e/development-media.spec.js tests/e2e/tabler-icon-settings.spec.js
  EXPECT: /\d+ passed \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=20cbffeb55aeffebf24b48993bdbda4532584a3a4019937481d648aa8d5ba177; exit=0; EXPECT=matched; output-sha256=4f0ed3ec509df0713d78d1eb91bb4dcc3e6205aef4e05ba5b29fe20070c9a4f1; output-bytes=2034; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] MEDIAFIX03: В текущей локальной базе сохранены связи аватаров и рабочих изображений. Браузер декодирует изображения с локального сайта.
  EVIDENCE: Chromium декодировал портреты трёх ролей, снимки в медиакаталоге администратора, логотип, обложку и галерею Tech Corp, фотографии вакансии и категории. Повторный посев сохранил идентификаторы назначений и ссылки на файлы.

### Единый полноширинный макет кабинетов

- [x] WORKSPACE01: Три роли используют общую оболочку и собственную навигацию и действия. Сохраняются доступные имена, управление панелями и контекст компании.
  CHECK: npx vitest run tests/js/audiences/layouts.test.js
  EXPECT: /Test Files\s+1 passed/
  EVIDENCE: automatic-evidence=v1; definition-sha256=a7dac275882ed68b2a6f3cc3ae99b57f1e11dc2d80894e1b735a4db1e0ec1d12; exit=0; EXPECT=matched; output-sha256=ac69a3d06d1f5044ef2cd1e73351b4ff59aa30338750c0a84b28f64397112e2a; output-bytes=322; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] WORKSPACE02: На широком экране меню и рабочая область соискателя занимают всю доступную ширину, а мобильные пункты и кабинетные маршруты работают с клавиатуры.
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/navigation-shell.spec.js tests/e2e/shared-navigation.spec.js tests/e2e/accessibility.spec.js
  EXPECT: /\d+ passed \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=06f7bda29fb4d370410ce0bfa0401b596067f14d7f3ef3c486c35b361bae5207; exit=0; EXPECT=matched; output-sha256=b6230acaef7d559e2610a2a3a9eb662c2f8cff8b2e849b61339d3f29bb1a2eea; output-bytes=4222; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] WORKSPACE03: На `jobboard.test` проверены ширина, сворачивание и переходы трёх кабинетов под действующими тестовыми аккаунтами.
  EVIDENCE: Chromium вошёл под каждой ролью, проверил ширины 390, 1728 и 3440 px, сворачивание до 72 px, навигацию клавиатурой и раскрытие нижнего меню соискателя. После применения существующих локальных миграций сводка соискателя загрузила данные по штатному API.

### Демонстрационные данные кадрового резерва

- [x] TALENTSEED01: Штатный сидер наполняет кадровый резерв компании тестового работодателя, повтор сохраняет записи и редакторские изменения, а запуск в рабочей среде не создаёт данных.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Database/TalentPoolSeederTest.php
  EXPECT: "result":"passed"
  EVIDENCE: automatic-evidence=v1; definition-sha256=7ca6569f3af03f9b04a772e3681d2d7550416f83f55cd0c8c37a07eafa56aa85; exit=0; EXPECT=matched; output-sha256=b58f2a863b33abca3e74f68f00a90b329c132e823f6671dcc392667f847a7c37; output-bytes=92; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] TALENTSEED02: Обычный маршрут кадрового резерва локального работодателя открывает наполненные списки и показывает кандидатов, заметки и сроки хранения.
  EVIDENCE: Chromium вошёл под тестовым работодателем в Tech Corp, открыл все списки, проверил заметки и сроки и перешёл к исходному отклику.

### Флаги языков и стран во всех разделах

- [x] FLAGS05: Профиль и поиск соискателей отображают код только для страны, уже доступной текущей аудитории.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/ApiResources/Leaf112/AudienceProjectionTest.php tests/Feature/Cabinets/Employer/CandidateSearchCenterTest.php tests/Feature/VersionedApi/OpenApiContractTest.php
  EXPECT: "result":"passed"
  EVIDENCE: automatic-evidence=v1; definition-sha256=de3fafdf30d736ba6c97a4d246110c3068cbefa75eb407958d86bcf34f0c6847; exit=0; EXPECT=matched; output-sha256=9d882b47d59e841e9907a16d04844e50fbd1a2a81d6f02f1c40ce3c480278a38; output-bytes=96; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] FLAGS01: Управление языками, редакторы переводов и общие поля показывают флаги рядом с языками и странами, сохраняя текстовые подписи и текущее управление.
  CHECK: npx vitest run resources/js/modules/identity/tests/auth-views.test.js tests/js/components/form-library/fields.test.js
  EXPECT: /Test Files\s+2 passed/
  EVIDENCE: automatic-evidence=v1; definition-sha256=fd63df55344e26a4bcbd2a29ecc4f7aac5c875e5bae0175cbd1b420039c62c68; exit=0; EXPECT=matched; output-sha256=37b5b29ff812c50c0ee21d36fe13065b3a589000bacd6397c6d740798464aa39; output-bytes=390; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] FLAGS02: Публичный сайт и кабинеты используют локальные SVG для распознанных кодов. Для неизвестных кодов доступны текстовые подписи.
  CHECK: npm run test:e2e -- --project=chromium --project=firefox --isolate tests/e2e/language-country-flags.spec.js
  EXPECT: /4 passed \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=ba085d899fb41887c236e548f09a3697da30669bd90491084d94e5714baa9bea; exit=0; EXPECT=matched; output-sha256=e0ec2d101b2195166876d3c41993f3537d5baefd598cc2e2838c86e1719f6143; output-bytes=1276; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] FLAGS03: Браузер на текущем локальном сайте загружает SVG с Vite, показывает их в управлении языками и географией и даёт выбирать язык с клавиатуры.
  EVIDENCE: Chromium открыл страницу управления языками, декодировал флаги, открыл список с клавиатуры, сменил значение, проверил редактор переводов, дерево географии и гостевую регистрацию. Запросы SVG ушли на локальный Vite.
- [x] FLAGS04: API каталога стран выдаёт код, сохраняя прежний контракт других ветвей.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Jobs/JobDiscoveryGeographyTest.php tests/Feature/VersionedApi/OpenApiContractTest.php
  EXPECT: "result":"passed"
  EVIDENCE: automatic-evidence=v1; definition-sha256=357d9b61d8640e790cba31594d9ef688172a6647ff80addaacd9175784dc5e26; exit=0; EXPECT=matched; output-sha256=bab86ac67b28d7ff17ddade18c8066c596ad25fcf24686e4ca6f0a2310f93a41; output-bytes=93; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries

### Тестовый вход, сообщения и флаги

- [x] AUTHUI01: Действующие тестовые реквизиты открывают кабинеты администратора, соискателя и работодателя в локальной среде. Производственный HTML не содержит тестовых реквизитов.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Account/DevelopmentSignInTest.php
  EXPECT: "result":"passed"
  EVIDENCE: automatic-evidence=v1; definition-sha256=039e9ee734f0670f8629c2381af63151908909b77084a72a5ba6384997ba4dda; exit=0; EXPECT=matched; output-sha256=46f45f41b585c6953a4b73bc07a2cd00f3c9ff0b362be062ae6defec192e5451; output-bytes=94; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] AUTHUI02: Форма входа показывает поля и общие ошибки в едином доступном компоненте. Сохраняются переход к полю, второй фактор и остальные формы аккаунта.
  CHECK: npx vitest run resources/js/modules/identity/tests/auth-views.test.js tests/js/components/form-library/fields.test.js
  EXPECT: /Test Files\s+2 passed/
  EVIDENCE: automatic-evidence=v1; definition-sha256=fd63df55344e26a4bcbd2a29ecc4f7aac5c875e5bae0175cbd1b420039c62c68; exit=0; EXPECT=matched; output-sha256=33612a007f3d8e1ddd61c28d4c92d7c7a4f56d86dc28fa651074776b512c99af; output-bytes=391; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] AUTHUI03: Собранное приложение показывает флаги, локализованную ошибку, перевод фокуса к полю и сохраняет адаптивность.
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/account.spec.js
  EXPECT: /\d+ passed \(/
  EVIDENCE: automatic-evidence=v1; definition-sha256=ff58a71462635d0f2a7e48ff06823631d6872a8f2e194154a08519cc8db5f2ae; exit=0; EXPECT=matched; output-sha256=dadd60f89c0388dea4956acec6146eda18e618b1d2d415ba3a39a15a8d610a37; output-bytes=2143; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=739b0763c5da/61 entries
- [x] AUTHUI04: Локальный сайт с Vite отображает флаги и открывает кабинеты трёх указанных в форме тестовых ролей.
  EVIDENCE: Chromium вошёл через штатную форму в каждый кабинет, декодировал SVG с адреса Vite и подтвердил отсутствие горизонтальной прокрутки на широком и узком экранах. Axe проверил основную область страницы.
- [ ] AUTHUI05: Все три роли доступны на отдельном демонстрационном стенде с синтетическими данными. Рабочие учётные записи защищены.
  EVIDENCE: Адрес отдельного стенда отсутствует. На производственной браузерной фикстуре панель отключена.

### Четыре публичных документа на всех языках

- [x] POLICY01: Privacy, Terms, Cookies и Accessibility содержат прямые редакции на всех языках публичного сайта. Повторный посев сохраняет редакторские правки и историю.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Content/PublicPolicyPagesTest.php
  EXPECT: "result":"passed"
  EVIDENCE: PHPUnit сверил опубликованные языки, первый HTML, XML-карту, отказ чужой роли, повторный посев и сохранение истории и правок.
- [x] POLICY02: На каждом штатном URL первый HTML и Vue показывают ту же редакцию. Сохранены управление языком, доступность, обычные ссылки и версия согласия.
  CHECK: npm run test:e2e -- --isolate tests/e2e/public-policies.spec.js tests/e2e/public-help.spec.js tests/e2e/account.spec.js
  EXPECT: \d+ passed \(
  EVIDENCE: Chromium сверил прямые редакции без JavaScript. После запуска Vue проверены переключение языка, отсутствие прокрутки на узком экране, axe, сохранение настройки cookie, категория обращения и обе регистрации.
- [x] POLICY03: Тексты сверены с поведением сайта. Рабочий выпуск подтверждён на всех четырёх адресах.
  EVIDENCE: 13 декабря 2026 года сверены поведение и публикация страниц /privacy, /terms, /cookies и /accessibility на основном домене, первый HTML и Vue. Подтверждение сведений об операторе и сроках хранения у владельца остаётся отдельной редакционной задачей.

### Условия регистрации и письмо подтверждения

- [x] REG01: Начальная редакция доступна через действующий API на активных языках. Повторный посев сохраняет редакторские публикации и черновики.
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Content/RegistrationTermsSeederTest.php tests/Feature/Account/AccountWorkflowTest.php
  EXPECT: "result":"passed"
  EVIDENCE: PHPUnit прошёл на новой SQLite. Все системные языки также проверены по HTTPS на локальном сайте.
- [x] REG02: Обе формы регистрации показывают условия, отправляют актуальную версию и переходят к подтверждению адреса.
  CHECK: npm run test:e2e -- tests/e2e/account.spec.js
  EXPECT: \d+ passed \(
  EVIDENCE: Chromium прошёл штатную регистрацию и axe для обеих ролей. Клавиатурное раскрытие и адаптивность проверены на локальном сайте.
- [x] REG03: SMTP принимает письма новых соискателя и работодателя, переход по ссылке подтверждает адрес в изолированной базе.
  EVIDENCE: Mailpit принял письма на литовском для обеих ролей. Реальные ссылки из писем меняют статус в API аккаунта с `false` на `true`.
- [ ] REG04: Доставка на внешний ящик из рабочей среды подтверждена.
  EVIDENCE: В Elatray найдены настройки локального транспорта. SMTP-доступ для рабочего сервера не предоставлен.

### Публичный каталог профессий и план языкового охвата

- [x] OCC26: На обычных маршрутах категорий и профессий подпись ESCO отсутствует в первом HTML и после запуска Vue на всех активных языках
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/public-job-discovery.spec.js
  EXPECT: passed
- [x] OCC27: План расширения фиксирует данные на старте, все активные локали, критерии полного охвата, сохранение ссылок и порядок выпуска
  EVIDENCE: Сверены официальный набор, рабочие ссылки и прямые названия. [План](docs/reports/public-occupation-coverage-plan.md)

### Продолжение дерева профессий JOB-009

- [x] OCC24: Данные ESCO и ISCO включают подсказку в форме, недоступные профессии отклоняются действующими проверками, а статусы источника остаются справочными
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/JobCategories/OccupationCatalogTest.php
  EXPECT: "result":"passed"
- [x] OCC25: Работодатель выбирает сертификат из общего справочника без рекомендаций, переносит его между списками и сохраняет черновик
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/job-category-tree.spec.js
  EXPECT: passed
- [x] OCC21: Дополнительные ветви выводят реальные профессии по тому же ID и проверяют принадлежность при записи вакансии
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/JobCategories/OccupationCatalogTest.php tests/Feature/Jobs/JobFormWorkflowTest.php
  EXPECT: "result":"passed"
- [x] OCC22: Администратор редактирует допустимые связи, снятые назначения переживают повторный посев, чужая роль и устаревшая редакция получают отказ
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/JobCategories/OccupationLinksTest.php
  EXPECT: "result":"passed"
- [x] OCC23: Vue проверяет чистый и заполненный выбор, права, сохранение и чтение после перезагрузки через штатный кабинет
  CHECK: npm run test:e2e -- --project=chromium --isolate tests/e2e/job-category-tree.spec.js
  EXPECT: passed

### Архитектура запросов через Eloquent

- [x] ORM01: Каталог вакансий сохраняет фильтры, счётчики, порядок и контракт ресурсов
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Jobs/PublicJobDiscoveryTest.php tests/Feature/Jobs/JobDiscoveryGeographyTest.php tests/Feature/Jobs/JobDiscoveryTaxonomyTest.php
  EXPECT: "result":"passed"
- [x] ORM02: Справочники и географический поиск сохраняют подписи, сортировку и пагинацию через Eloquent
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/GeographyApiTest.php tests/Feature/JobCategories tests/Feature/Localization/TranslationWorkspaceTest.php
  EXPECT: "result":"passed"
- [ ] ORM03: Общий синтаксический аудит собственных запросов завершается без нарушений
  CHECK: composer check:eloquent
  EXPECT: Database architecture passed
- [x] ORM04: Модельная диагностика SQLite обнаруживает нарушение внешнего ключа и сохраняет сведения об индексах
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Database/SqliteDiagnosticsTest.php
  EXPECT: "result":"passed"
- [x] ORM05: Проверка AST отличает выполняемые обращения к базе в Blade от примеров и комментариев
  CHECK: node tools/testing/testing.mjs test --compact tests/Unit/Architecture/DatabaseArchitectureTest.php
  EXPECT: "result":"passed"
- [x] ORM06: Результаты и счётчики каталога учитывают блокировку и удаление аккаунта работодателя
  CHECK: node tools/testing/testing.mjs test --compact tests/Feature/Jobs/PublicJobDiscoveryTest.php --filter=test_discovery_omits_jobs_and_company_facets
  EXPECT: "result":"passed"

`composer check:database-architecture` проверяет собственный PHP через AST и возвращает ошибку для raw SQL, ручных связей, физических имён таблиц и обхода ORM. Узкие режимы доступны через `jobboard:architecture:raw-sql`, `jobboard:architecture:table-names` и `jobboard:architecture:relationships`. Отдельные регрессии проверяют прежние данные, новые миграции, изоляцию компаний, форму ответа и измерения одинаковых фикстур. Критерий общего нулевого остатка остаётся открытым. [Приёмка и замеры](docs/reports/eloquent-only-database-modernization.md#остаток-строгой-проверки)

### Управляемая конфигурация

- Группа `seeders` проверяет штатный посев, повтор, сохранение правок, ограничение демонстрационного посева и сверку установленных ключей.
- Группа `menus` сверяет декларации навигации с живым маршрутизатором, встроенными переводами, иконками и разрешениями. Серверный сценарий проверяет запись порядка шапки и условное чтение с ETag.
- Строгий аудит `php artisan jobboard:platform:audit --full --strict` дополнительно проверяет открытые критерии §195–249 по задачам. [Результаты](docs/execution/TEST_RESULTS.md#приёмка-стандартизации-платформы) · [Матрица](docs/execution/PLATFORM_COVERAGE.md)

### Межстрочный интервал и отступы текста

- [x] TYPE1: Основной и дополнительный текст имеет согласованные интервалы, списки и абзацы разделены на мобильном и широком экране
  EVIDENCE: Chromium измерил интервалы в журнале и форматированном документе. Storybook подтвердил размеры типографических ролей и проверку изменившихся эталонов.
- [x] TYPE2: При пользовательских интервалах WCAG 2.2 работают поиск и сброс журнала, страница сохраняет ширину экрана
  EVIDENCE: Chromium подтвердил срабатывание клавиатуры, возврат фокуса и отсутствие горизонтальной прокрутки в проверенных ширинах.

### Слияние данных при публикации

- [x] PROD1: Рабочий домен обслуживает актуальную сборку и её файлы.
  EVIDENCE: Манифест, точка входа JavaScript и CSS рабочего сайта побайтно совпали со сборкой. В Chromium открыты новая запись журнала и галерея компании.
- [x] PROD2: На рабочей SQLite применены все миграции выпуска и проверены внешние ключи.
  EVIDENCE: Сервер сверил журнал миграций с комплектом PHP-файлов. Локальный запускатель подтвердил его контрольную сумму при повторе. Проверка внешних ключей прошла в транзакции переноса.
- [x] PROD3: Конфликты разобраны, повтор сохраняет серверные правки и связанные файлы.
  EVIDENCE: Счётчик просмотров оставлен рабочим. Повторный запуск не добавил и не изменил записей. Список конфликтов пуст. Реальные изображения выданы по HTTPS.

- [x] DATA1: Первичный импорт, повтор и коллизии идентификаторов проверены на новых фикстурах
  EVIDENCE: При совпадении идентификаторов серверная запись сохранена, связанные строки получили корректные ссылки. При редактировании разных полей сохранены оба изменения.
- [x] DATA2: На действующей базе проверены миграции, импорт, повтор и получение содержимого через публичный API
  EVIDENCE: Повтор не создал дублей. Публичные списки вакансий и компаний получили перенесённое содержимое. Проверка внешних ключей прошла внутри транзакции.

Запускайте `composer jobboard:verify` для полной строгой проверки или `composer jobboard:quick` для быстрой проверки рабочего дерева. `npm run quality` и `composer quality` вызывают тот же runner. Команда `npm run quality -- --list` выводит имена групп. Например, `npm run quality -- api frontend architecture` проверяет контракт, интерфейс и границы. В каждой выбранной группе выполняются и оставшиеся применимые команды после отказа. Запускайте проверки в рабочем дереве. Локальные JSON-метаданные сохраняются в `test-results/execution/`. Прогоны хранятся в [журнале проверок](docs/execution/TEST_RESULTS.md), а правила приёмки конкретных задач в [реестре](docs/execution/TASKS.md). [Профили и команды](docs/execution/COMMANDS.md)

### Единая ширина страниц

- [x] WIDTH1: Содержимое публичных страниц, включая фильтры и список журнала, совпадает с краями шапки и подвала на широком экране и телефоне
  EVIDENCE: Chromium проверил границы на локальном домене, отдельно совпали форма и список журнала.
- [x] WIDTH2: Вход и экран ошибки используют общие границы сайта, а страницы кабинетов заполняют область своего макета
  EVIDENCE: Браузерные фикстуры подтвердили края шапки и содержимого всех кабинетов, прямой вход и экран ошибки проверены на локальном домене.
- [x] WIDTH3: Поиск и сброс в журнале сохраняют ширину страницы и доступные элементы управления
  EVIDENCE: Пройдены фильтры, сброс, повторное открытие адреса, переход из подвала и проверка переполнения.

### Публикация через FTP

- [x] FTP1: При передаче готовой сборки рабочего дерева через `--release-dir` запускатель `deploy.command` показывает план без записи с `--dry-run`
  EVIDENCE: Проверены сборка из файлов на диске и предварительная сверка на целевом FTPS. Без каталога выпуска запускатель использует указанную ревизию Git или HEAD.
- [x] FTP2: Штатный запуск показывает прогресс, остаток файлов и оценку времени, а повтор использует сведения об удачной загрузке
  EVIDENCE: Тест на отдельном FTP подтвердил вывод и пропуск уже загруженных файлов при повторе.
- [x] FTP3: Устаревшие файлы выпуска удаляются после загрузки, данные приложения и неизвестные серверные файлы сохраняются
  EVIDENCE: Тесты подтвердили переход между выпусками и сохранили синтетические настройки, базу, кеш и пользовательский файл.
- [x] FTP4: Ошибка передачи останавливает выпуск до удаления старых файлов, повтор восстанавливает публикацию
  EVIDENCE: Отклонённая замена файла сохранила прежний выпуск. Повтор завершил передачу и очистку.
- [x] FTP5: Параметры и пути целевого аккаунта сверены перед первой рабочей публикацией
  EVIDENCE: Контрольная загрузка подтвердила соответствие FTP-корня поддомену и рабочий PHP 8.5.
- [x] FTP6: Приложение работает прямо из веб-корня, а локальный запускатель и персональные данные закрыты
  EVIDENCE: HTTPS и Chromium подтвердили главную, проверку состояния, журнал и публичный API. Запросы к рабочим данным получают 403. По FTPS подтверждено отсутствие локального запускателя и временных каталогов.
- [x] FTP7: Полная перезапись исправляет подмену содержимого с сохранением размера, исключает перенос локальных записей и проверяет результат до удаления старых файлов
  EVIDENCE: `tests/deployment/test_ftp_release.py` воспроизводит изменение той же длины и проверяет ограничения `--force-upload`. `tests/deployment/test_release_bundle.py` запускает обработчик PHP и проверяет остановку при несовпадении SHA-256. В рабочем выпуске от 12 декабря 2026 года сервер подтвердил контрольные суммы записанных файлов. Повторный запуск без принудительной передачи показал пустой план.

### Аудит текстов во всём проекте

- [x] PT1: Обнаруженные тексты Vue, Blade, HTTP и почтовых сообщений получаются из языковых каталогов
  EVIDENCE: PHPUnit и браузерные сценарии подтвердили локализованные ошибки HTTP, представления, письма и подписи. Каталоги и реестр использования прошли проверку.

- [x] PT2: Обнаруженные тексты консольных команд и конфигурации получаются из языковых каталогов
  EVIDENCE: Проверены штатные вызовы Artisan и пояснения реестра перечислений во встроенных локалях. Машинные ответы сохраняют структуру.

- [x] PT3: Аудит сообщает об обнаруженных литералах как об ошибках и подтверждён отрицательными тестами
  EVIDENCE: Отрицательные тесты Vitest выявляют текст в Vue, ответах, справке консоли и конфигурации. Общий аудит и сверка реестра прошли.

### Описания технических перечислений

- [x] ET1: Реестр технических перечислений содержит ключи, а штатная команда выводит локализованные объяснения
  EVIDENCE: Вывод `enums:discover` совпал с языковыми файлами для всех поставляемых локалей. Структура JSON сохранилась.

- [x] ET2: Проверка выявляет отсутствующие переводы технических описаний и сохраняет контракты перечислений
  EVIDENCE: PHPUnit подтвердил обнаружение пропуска в `enums:check --active`, действующие подписи и API. Проверки реестра ссылок и генерации TypeScript прошли.

### Развёртывание на Serveriai.lt

- [x] SH1: Composer и серверные тесты проходят на PHP 8.5 с чистыми тестовыми данными
  EVIDENCE: Composer подтвердил production-требования lock-файла, полный PHPUnit на PHP 8.5.12 прошёл.

- [x] SH2: Сборщик готовит `public_html` и закрытый каталог приложения с рабочими статическими файлами и без локальных данных
  EVIDENCE: В изолированной фикстуре подтверждены манифест Vite, зависимости без dev-пакетов и отсутствие рабочей `.env`, SQLite, кеша и загруженных документов.

- [x] SH3: Apache с корнем `public_html` обслуживает интерфейс, API и ассеты, а закрытые файлы недоступны через HTTP
  EVIDENCE: Apache 2.4 и PHP-FPM 8.5 обслужили корень, прямой маршрут кабинета, API, OpenAPI и статические файлы. Контрольный публичный файл выдан, закрытые контрольные значения по HTTP недоступны.

- [x] SH4: Сценарий загрузки и ограничения общего хостинга сверены с руководством Serveriai.lt
  EVIDENCE: Проверены официальные инструкции DirectAdmin, PHP, mod_rewrite, HTTPS и cron. Модули и файловые права целевого аккаунта проверяются при выпуске.

### Флаги стран

- [x] CF1: Общие географические поля показывают флаги у вариантов и выбранной страны, а неизвестные коды сохраняют доступную подпись
  EVIDENCE: Vitest проверил варианты и выбранную страну. Декоративное изображение выводится при наличии локального файла, подпись рендерится независимо.

- [x] CF2: Списки стран и множественный выбор отображают флаги, сохраняя исходные значения форм
  EVIDENCE: Сверены представления географии, предпочтений и вакансии. Множественный выбор сохраняет коды стран и удаляет выбранное значение через общую кнопку.

- [x] CF3: Файлы флагов входят в локальную сборку и открываются в браузере из `public_html`
  EVIDENCE: Apache выдал SVG из сборки, Vite включил лицензию, Chromium загрузил флаг в мобильном сценарии.

### Переводы фильтров и очистка полей

- [x] FL1: Подписи и штатные значения фильтров локализованы для активных языков, выбранные значения сохраняются при смене языка
  EVIDENCE: Пройдены `ReferenceCatalogTest`, проверка данных рабочей SQLite в режиме чтения и литовский сценарий Chromium с выбранной категорией.

- [x] FC1: Крестик рядом с заполненным полем очищает значение, возвращает фокус и имеет доступное имя
  EVIDENCE: Vitest подтвердил действие и отключённое состояние. Chromium подтвердил положение справа, доступное имя, очистку и возврат фокуса с клавиатуры.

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

- [x] G6: Проверка стилей сверяет палитру и токены, компонентные тесты монтируют библиотеку Vue.
  CHECK: npm run check:styles && npm run test:component && echo COMPONENTS_VERIFIED
  EXPECT: COMPONENTS_VERIFIED
  EVIDENCE: Локальные проверки стилей и компонентов прошли. Снимки, интерактивные сценарии и длинные подписи дополнительно проверены в Chromium.

- [x] G7: Chromium сравнивает интерфейс с проверенными эталонами без изменения PNG
  CHECK: npm run test:visual -- --reporter=line && echo VISUAL COMPARISONS VERIFIED
  EXPECT: VISUAL COMPARISONS VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=cef88b45274e3268de43a3734d4e259d6037efbe80f81aa52cdd566c5458b986; exit=0; EXPECT=matched; output-sha256=c14b367814aa33626c3ce0f37abb27835dfeb2336c166b640dfd3aa2e2557f0a; output-bytes=1290; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=dca277a3cb4a/67 entries

- [x] G8: Цветовые пары соответствуют своим ролям и порогам WCAG 2.2 AA
  CHECK: node .unlazy/jobboard-ui-docs/verify-design.mjs
  EXPECT: DESIGN TOKENS VERIFIED
  EVIDENCE: automatic-evidence=v1; definition-sha256=5865cb812c390db640fbdf271df3ce665c2edaf332eb71c42d92de2a1e1477bc; exit=0; EXPECT=matched; output-sha256=520bc13dc5f1352ba99c0894805ded920fedf817cea9730826d1aa7235f1eb68; output-bytes=127; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=e67239fc55cf/67 entries

## Проверки результата

Проверка `visual` из `php artisan jobboard:check` сравнивает эталоны компонентов Vue, запускает адаптивный аудит действующих страниц и сверяет реестр маршрутов. Совпадение снимков подтверждает конкретные состояния из набора Playwright. Расширение покрытия и проверки по ролям ведутся в [визуальной матрице](docs/execution/VISUAL_COVERAGE.md). [Порядок запуска](docs/execution/COMMANDS.md#проверки-качества-и-инструменты)

Проверка `visual-routes` сверяет сгенерированный реестр и открывает каждую страницу на изолированной базе для её штатной аудитории. Отдельные фикстуры сохраняют применимые серверные квоты. Снимки, проверка axe и исход каждого маршрута записываются Playwright. [Команды](docs/execution/COMMANDS.md#проверки-качества-и-инструменты)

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

- [ ] G14: Все API и legacy-сценарии приведены к утверждённым контрактам, стилю и локализации с регистрацией замеров
  EVIDENCE: Точные исключения статического анализа, покрытие исполняемых схем и замеры перечислены в итоговом отчёте. Единая локализация работает для заявленных локалей. Инвентаризация всех составных строк, редакторская проверка и RTL каждого экрана и формата документов остаются открытыми.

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

- [x] G22: Версия v1 имеет канонические группы, защиту транспорта и проверяемые контракты
  EVIDENCE: PHPUnit сверяет зарегистрированные маршруты и OpenAPI, проверяет совместимые ответы, cookie и CSRF, ограниченные токены, ETag, языки, лимиты и повторы откликов. CI контролирует соответствие опубликованной спецификации. См. docs/api.md.

- [x] G23: Подтверждённые бюджеты SQL и поисковый индекс проверены на SQLite
  EVIDENCE: Регрессии воспроизводят рост числа запросов при увеличении числа компаний и географических фильтров. Проверены составные индексы, курсоры диалогов и уведомлений, страницы языков и доступных резюме, версия резюме в отклике, пакетный экспорт и точные суммы. Исходные и итоговые лабораторные показатели приведены в docs/performance.md. Открытые области полного аудита перечислены в итоговом отчёте.

- [x] G24: Необходимость PHP-пакетов и условия их совместимости подтверждены
  EVIDENCE: Сверены стабильные выпуски, решения Composer, работающие сервисы и требования среды. Документация фиксирует несовместимость HTML Purifier, ограничение Pulse и заброшенную транзитивную зависимость разработки. Манифест, lock-файл и политика мониторинга сохранены. Синтетическая проверка исключила приватные значения из агрегата API. См. docs/reports/php-dependency-review.md.

- [x] G25: Справочные варианты связаны с рабочими формами и фильтрами, совместимость и границы ESCO подтверждены
  EVIDENCE: PHPUnit проверяет метаданные, иерархию, совместимость, приватность причин и обратимость входящих изменений схемы на тестовой SQLite. Браузер проверяет редактирование справочника с клавиатуры, смену языка, публикацию вакансии, фильтр кандидатов и причину отказа. Описание границ и источников приведено в docs/modules/reference-catalogs.md и docs/reports/esco-reference-import.md.

- [x] G26: Предметные модули и общие клиентские слои используют согласованные пути и строгую проверку TypeScript
  EVIDENCE: Проверены структура каталогов, границы импортов, разрешение маршрутов, `vue-tsc`, сборка, Storybook, Vitest, Playwright и визуальные сравнения. Границы проверки JavaScript и требования к новому коду приведены в docs/frontend.md.

- [x] G27: Vue использует единый транспорт, серверный кэш и типизированные операции предметных модулей
  EVIDENCE: Тесты Axios и TanStack Query подтверждают ключи сессии, компании и параметров, отмену, инвалидирование, CSRF и отсутствие автоматического повтора записи. Playwright проверяет сохранение формы и доступное сообщение 422. Архитектурная проверка блокирует прямые вызовы транспорта из Vue-компонентов.

[Реестр](docs/cabinets/register.md) · [Результаты модернизации](docs/reports/ultimate-modernization-report.md) · [Тестирование](docs/testing.md)

## Границы HTTP-слоя

Команда архитектурной проверки контролирует прямые операции SQL, хранилища и уведомлений в контроллерах и использование транспорта HTTP в Actions. Делегированные выборки проверяются по списку источников API, а ранее согласованные исключения хранятся по точным выражениям. [Описание проверок](docs/testing.md#команды) · [Контракт слоя](docs/backend.md#контроллеры-и-предметные-операции)

## Самостоятельные предметные действия

`IndividualActionsTest` проверяет наличие одной типизированной точки входа у каждого обязательного действия. PHPUnit проверяет дубликаты, откат, устаревшие состояния и изоляцию. Для повторов с записью в SQLite используется отдельная файловая фикстура и параллельные PHP-процессы. [Команды и охват](docs/testing.md#команды)

## Полная граница HTTP-валидации

Контроллеры и ресурсы получают проверенные параметры, пагинацию и контекст компании. Методы записи имеют схемы операций. Актуальные права и условия записи проверяются в предметной транзакции. Неподдерживаемые параметры и границы идентификаторов проверяются через HTTP на новых фикстурах. [Граница ввода](docs/validation.md) · [Регрессии](tests/Feature/HttpValidation) · [Результаты](docs/reports/ultimate-modernization-report.md#полная-граница-http-валидации)

## Локализация

Приёмка архитектуры охватывает управляемый реестр языков, совместимый API, ленивую загрузку предметных групп, сохранение предпочтения, RTL в общей оболочке, серверные словари и автоматический аудит каталогов. Полнота именно составных строк и качество текста проверяются отдельно по сценариям. [Проверки](docs/testing.md#локализация) · [Фактический охват](docs/reports/ultimate-modernization-report.md#единая-архитектура-локализации)

## Схема данных и фикстуры

Приёмка проверяет соответствие целевых сущностей действующей схеме, рабочие фабрики, целостность новых и исторических записей и запрет демонстрационного посева в производственном окружении. Публичный контракт навыков сохраняется, новую административную возможность проверяет браузерный сценарий. Рабочая SQLite для проверки открывается в режиме чтения. [Карта схемы](docs/reports/database-schema-audit.md) · [Проверки](docs/testing.md#схема-и-демонстрационные-данные)

## Зависимости интерфейса

Локально подтверждены чистая установка из lock-файла со строгими требованиями к соседним пакетам, дерево npm и аудит известных уязвимостей. Команды `npm run lint` и `npm run audit:dependencies` запускаются локально. ESLint и Stylelint отклонили контрольные ошибки. `npm run analyze:bundle` сформировала карту модулей из отдельной сборки. Vite, проверка архитектуры, проверка типов, Vitest, Storybook, сквозной набор Chromium с axe и визуальные сравнения прошли локально. [Доказательства и открытые результаты](docs/reports/frontend-dependency-review.md)

## Единый слой дизайна

`tools/architecture/design-system.mjs` проверяет палитру, контраст, встроенные стили, произвольные классы, уровни наложения и разделение CSS и Sass. Vitest проверяет общие точки входа. Chromium проходит публичные страницы и кабинеты, проверяет размеры иконок и границу адаптивной навигации. Playwright позволяет сравнить действующие эталоны и проверить уменьшенное движение. [Руководство](docs/design-system/tokens.md)

## Светлая палитра и состояния

`node tools/architecture/design-system.mjs --contrast-report` выводит контраст цветовых ролей подключённых палитр. Chromium проверяет видимый фокус и рамку поля, а Playwright подтверждает различимость статусов в системных цветах и наследование темы портальным диалогом. [Методика и пороги](docs/design-system/colors.md)

## Типографика, размеры и перенос

Архитектурная проверка контролирует размерные классы нативных заголовков. Chromium сверяет фактическое использование локального Inter, диапазоны главного заголовка и перенос ключевых значений на 320 px. Playwright проверяет размеры контролов, иконок и аватаров, минимальную сенсорную область и действующие визуальные эталоны. [Типографика](docs/design-system/typography.md)

## Общие компоненты и формы

Визуальные проверки Playwright монтируют действующие компоненты `Ui*` и `Form*` напрямую. Тесты проверяют блокировку действий таблицы, контракты слотов, выбор навыка с клавиатуры, смену шага при незавершённой проверке и закрытие подсказки после наведения. Запускайте линтеры, проверку типов, Vitest и браузерные сценарии кабинетов. [Библиотека](docs/design-system/components.md) · [Формы](docs/design-system/forms.md)

Для действий полей запускайте `npm run check:input-actions` и `npm run check:form-controls`. Полный профиль `jobboard:execution:verify --task=UI-013 --full` дополнительно проверяет сохранение административного параметра, повторный посев, клавиатуру, связанные географические значения, локальные вложения и редакторы. Маршрутный обход дополняет эти сценарии проверками ширины и доступности. [Отчёт](docs/reports/input-actions-modernization.md)

## Система иконок

Проверки `check:icons` подтверждают соответствие реестра экспорту `@tabler/icons-vue` и контролируют, какие пиктограммы входят в начальный пакет. `check:input-actions` сверяет разрешённые коды с каталогом и подписи с активными локалями. Сквозные сценарии проверяют доступные имена, декоративные стрелки и действие с клавиатуры. [Иконки и команды проверки](docs/design-system/icons.md)

## Раздельные макеты и навигация

Тесты маршрутов и компонентов проверяют шесть макетов, отдельные панели кабинетов, публикацию по правам и счётчики выбранной компании. Playwright проверяет диалоговые панели, Tab, Escape, переход по ссылке, границы адаптивности и переключение компании. Серверные тесты кабинетов проверяют действующие правила разграничения данных. [Навигация](docs/design-system/navigation.md) · [Права доступа](docs/cabinets/overview.md)

## Публичная главная

Серверные тесты сверяют публичность вакансий, сортировку по публикации, реальные группировки и новые параметры каталога. Chromium проверяет форму с автодополнением, переход по городской ссылке, счётчик и FAQ. Сборка не содержит удалённого баннера. [Главная](docs/modules/public-home.md) · [API](docs/api.md#публичная-главная-и-поиск-вакансий)

## Центр поиска вакансий

Серверные тесты проверяют общие фильтры двух каталогов, сравнение открытых сумм, радиус, справочники и неправильные структуры параметров. В Chromium проверяются переходы по URL, быстрый просмотр, доступность мобильного диалога, сохранение и повторное открытие поиска. [Журнал результатов](docs/reports/ultimate-modernization-report.md#центр-поиска-вакансий)

## Подробная страница вакансии

Серверные тесты проверяют выборку до четырёх доступных похожих вакансий, сортировку по общим навыкам, компактную проекцию и скрытие закрытых контактов. Клиентские тесты проверяют заполненные разделы, основные сведения, безопасные ссылки и якоря. Playwright проверяет перенос заголовка, зарплаты, контакта и хлебных крошек при 320 px, фокус закреплённой кнопки, буфер обмена, окно общего доступа, избранное, реальную отправку жалобы и доступность страницы через axe. [Отчёт](docs/reports/ultimate-modernization-report.md#подробная-страница-вакансии)

## Единая карточка вакансии

Серверные тесты сравнивают представление условий в публичных списках, исключают скрытые суммы и проверяют право на собственные статусы откликов и избранное. Сквозной сценарий проверяет клавиатурное добавление вакансии, переход к форме, сохранение версии CV при отклике, статус в избранном и профиле компании и выборку рекомендаций. [Отчёт](docs/reports/ultimate-modernization-report.md#единая-карточка-вакансии)

## Полнота формы вакансии

Серверные тесты проверяют черновик с неполными данными, права компании, неверный почтовый формат, валюту, дату, срок откликов и публикацию, несовместимые диапазоны и закрытие подачи. Клиент проверяет последовательность автосохранения, переход между этапами и восстановление фокуса. Chromium проверяет поля на мобильной ширине, перезагрузку, предпросмотр, публикацию и копирование. [Отчёт](docs/reports/ultimate-modernization-report.md#полнота-формы-вакансии)

## Регистрация и двухфакторная аутентификация

На `/register` и в обеих формах регистрации политика конфиденциальности, условия использования и контакты доступны по одной общей ссылке в подвале. Chromium проверил маршруты обеих ролей, мобильное меню, литовские подписи и раскрытие действующих условий рядом с согласием. [Проверки регистрации](docs/testing.md#вход-регистрация-и-восстановление-доступа)

Серверные тесты проверяют регистрацию обоих типов аккаунтов, подтверждение адреса, восстановление, ограничения частоты, выдачу токенов, секреты и однократное применение факторов. В Chromium проверяются подключение приложения-аутентификатора, завершение старой сессии, запрос второго фактора с клавиатурным фокусом, вход с резервным кодом и отключение. [Правила и проверка](docs/security.md#двухфакторная-аутентификация)

## Сводка и навигация кабинета соискателя

Проверяются девять профессиональных критериев полноты, дата опубликованной вакансии в совпадениях сохранённых фильтров, отдельные счётчики разрешённых просмотров и скачиваний, выдача отправленных предложений и заголовков уведомлений в пределах аккаунта. Сквозной сценарий проверяет сводку, ответ на предложение и переход к статистике в мобильном Chromium. [Руководство](docs/modules/candidate.md) · [Сводка измерений](docs/reports/ultimate-modernization-report.md#сводка-и-навигация-кабинета-соискателя)

## Профессиональный профиль соискателя

Проверяются раздельное сохранение форм, старые и новые имена контактных полей, сохранение языка аккаунта, границы текста и объёма фотографии, международный телефон, географические связи и домены профессиональных ссылок. Браузерный сценарий проверяет повторную загрузку и переход к полям с ошибками на мобильной ширине. [Контракт](docs/api.md#профессиональный-профиль-соискателя) · [Руководство](docs/modules/candidate.md#редактирование-профессионального-профиля)

## История работы соискателя

Проверяются правила периода, несколько текущих мест работы, представление занятости и навыков, сохранение правок после перезагрузки и принадлежность записей. Сценарий Chromium проходит создание, временную шкалу, изменение порядка, редактирование и удаление. Отдельная серверная проверка охватывает перестановку на границе страниц. [Руководство](docs/modules/candidate.md#история-работы) · [API](docs/api.md#записи-истории-работы)

## Образование, сертификаты, навыки, языки и портфолио

Приёмка проверяет пять редакторов в кабинете, периоды, границы текста, уникальность и принадлежность записей, разрешённые ссылки, MIME и выдачу файлов. В браузере проверяются поиск подтверждений с клавиатуры и отсутствие автоматически обнаруживаемых нарушений axe в основной части формы. [Сценарии](docs/testing.md#образование-сертификаты-навыки-языки-и-портфолио) · [Контракт](docs/api.md#образование-сертификаты-навыки-языки-и-портфолио)

## Предпочтения по работе

Приёмка проверяет отдельный редактор, частичное обновление, принадлежность данных, четыре статуса, нейтральность неизвестных критериев и влияние полей на подбор. Мобильный сценарий сохраняет локализованную сумму и проверяет возобновление и остановку выдачи. [Сценарии](docs/testing.md#предпочтения-по-работе) · [Контракт](docs/api.md#предпочтения-по-работе)

## Библиотека резюме

Приёмка проверяет структуру и права PDF и DOCX, язык сохранённой версии, выбор при отправке отклика, приватизацию старых ссылок и курсорный журнал. Мобильный сценарий охватывает конструктор, предпросмотр, PDF, копию и листание разрешённых скачиваний. Манифест сборки проверяет отдельный фрагмент конструктора. [Сценарии](docs/testing.md#библиотека-резюме) · [Контракт](docs/api.md#библиотека-резюме)

## Отклик на вакансию

Приёмка проверяет получателя, подтверждение передачи, условия письма и загрузки, принадлежность резюме, фиксацию версии, вопросы, повтор запроса и переход в историю. Закрытие диалога возвращает фокус. База ограничивает отправку одной записью на кандидата и вакансию. [Сценарии](docs/testing.md#отклик-на-вакансию) · [Контракт](docs/api.md#отклик-на-вакансию)

## История откликов соискателя

Приёмка проверяет списки и карточку владельца, время последнего публичного изменения, просмотр как событие, короткий список по явной настройке работодателя, отправленную версию резюме, письмо, ответы, встречи, сообщения, предложения и допустимый отзыв. Внутренние заметки, оценки и данные чужих откликов исключены. [Сценарии](docs/testing.md#история-откликов-соискателя) · [Контракт](docs/api.md#история-откликов-соискателя)

## Приватность соискателя

Приёмка проверяет настройки профиля и отдельных полей, скрытие от конкретных компаний, исключение скрытых значений из поиска, подбора и кеша, доступ к файлам, сохранение отправленной версии резюме, согласие на рассылку, отключение рекомендаций и заявки владельца. Браузерный сценарий проверяет исключение и восстановление доступа в мобильном кабинете. [Сценарии](docs/testing.md#приватность-соискателя) · [Правила](docs/privacy.md)

## Сводка и рабочие списки работодателя

Приёмка проверяет активную компанию, права роли и назначения на вакансии для счётчиков, аналитики, активности и рабочих списков. Избранное повторно проверяет видимость соискателя. Поиски сохраняют допустимые фильтры, предложения открываются через связанный отклик, календарь поддерживает клавиатуру. [Проверки](docs/testing.md#сводка-и-рабочие-списки-работодателя) · [Контракт](docs/api.md#сводка-и-рабочие-списки-работодателя)

## Редактор и публичный профиль компании

Приёмка проверяет создание, частичное изменение с правами выбранной компании, уникальный адрес, форматы реквизитов и географию. Публичная выдача исключает частные реквизиты и добавляет только явно опубликованные контакты. Изображения проверяются по фактическому типу, расширению и размеру, выдаются по действующей ссылке и становятся недоступны после удаления. Браузерные сценарии проверяют редактирование, доступную мобильную страницу, пагинацию, форматированный текст и смену языка. [Проверки](docs/testing.md#профиль-и-изображения-компании) · [Контракт](docs/api.md#профиль-и-изображения-компании)

## Команда компании и несколько работодателей

Приёмка проверяет членство в нескольких компаниях, одноразовое приглашение с адресным принятием, роли, индивидуальные ограничения, назначения, деактивацию, журнал и передачу владения. Проверяется отказ в доступе к чужому подразделению, назначению, списку приглашений и экспорту. [Проверки](docs/testing.md#команда-компании)

## Управление вакансиями работодателя

Приёмка проверяет таблицу и карточки, поиск, сортировку, фильтры и пагинацию, точные счётчики, изоляцию компаний, назначения и переходы по состояниям. Массовое действие должно отменяться целиком при недоступном идентификаторе или изменившемся состоянии. [Проверки](docs/testing.md#реестр-вакансий-работодателя) · [API](docs/api.md#реестр-вакансий-работодателя)

## Единое визуальное обновление

- [x] PV1: Общие токены, шапки, навигация, таблицы и поля применяются в публичной части и трёх кабинетах
  EVIDENCE: Сборка, Storybook и Chromium подтвердили размеры, фокус, прокрутку, переключение панели и управление столбцами.
- [x] PV2: Главная, поиск и страница вакансии, профили, кабинеты, ATS и администрирование проходят сквозные сценарии
  EVIDENCE: Сквозные сценарии проверили фильтры, отклик, профили, изменение этапов ATS и административную карточку.
- [x] PV3: Администратор сохраняет разрешённые параметры интерфейса. Обновление действует после перезагрузки и проверяется сервером
  EVIDENCE: PHPUnit, проверки OpenAPI и Chromium подтвердили валидацию и права, запись, чтение гостем и сохранение после перезагрузки.
- [x] PV4: Маршруты проверены в Chromium на настольном и мобильном размере. Сохранены пары снимков и результаты проверки доступности
  EVIDENCE: Локальный отчёт содержит пары снимков на 390 и 1440 px, открытые панели и протокол Chromium с axe.
- [x] PV5: Интерфейс, подписи пиктограмм и отображаемые перечисления берутся из каталогов. Сборка и архитектурные проверки проходят
  EVIDENCE: Аудит каталогов, реестр, проверка перечислений, смена локалей, Vite и архитектурный анализ прошли.

- [x] PV6: Публичная часть и кабинеты не создают URL с фрагментами. Действия, фокус и одноразовые приглашения работают
  EVIDENCE: Playwright подтвердил чистые адреса, клавиатурный фокус, фильтры, отклик, онбординг и приглашения отдельным кодом.

## Публичный журнал изменений

Приёмка проверяет переход из подвала по клавиатуре и прямое открытие страницы, сохранение литовского текста при смене языка сайта, хронологию от первого коммита и понятные описания для затронутых аудиторий. Администратор открывает журнал через ссылку возврата на публичный сайт. Соседние ссылки помощи и правовых документов сохраняют рабочие переходы. Для последующих изменений применяется редакционное правило проекта. [Сценарии Chromium](tests/e2e/changelog.spec.js) · [Руководство](docs/modules/public-home.md#журнал-изменений)

## Обязательный журнал по разделам

Приёмка проверяет перенос прежних записей в JSON со списком дней и разделами внутри дня. Для штатного коммита с изменениями нужна новая запись в индексе Git. Проверки охватывают реальный коммит на отдельной фикстуре, структуру JSON, локальный адрес и разделы страницы в Chromium. [Проверки](docs/testing.md#журнал-изменений) · [Реестр](docs/cabinets/register.md#обязательное-обновление-журнала-по-разделам)

Сверка с историей Git, текущим кодом и сценариями подтверждает сохранение прежних записей и добавление пропущенных результатов. Проверяется наличие отдельного итога каждого запроса и уточнения, включая запросы на разбор. [Реестр сверки](docs/cabinets/register.md#сверка-журнала-с-кодом-и-запись-каждого-запроса)

## Поиск и фильтры журнала изменений

Приёмка проверяет совместное применение слов, раздела и даты, поиск без литовской диакритики, повторное открытие адреса, возврат, пустую выдачу и сброс с возвратом фокуса. Дата остаётся заголовком группы, а условия поиска не меняют язык журнала. [Сценарии Chromium](tests/e2e/changelog.spec.js) · [Руководство](docs/modules/public-home.md#журнал-изменений)

## Повторная сверка журнала и выравнивание иконок

Приёмка проверяет отдельные литовские записи обоих запросов, сохранение прежних результатов и поиск в публичном журнале. Chromium сравнивает вертикальные центры иконки и полной подписи в регистрации и мобильной панели соискателя. Проверяются размеры целей, место под панелью и возврат фокуса. [Реестр сверки и правило выравнивания](README.md#компоненты-страниц-и-формы-13-декабря-2026-года).

## Обновление регистрации и справки

Приёмка проверяет, что посетитель различает роли, знает требования и следующие шаги, открывает ответы и проходит регистрацию в обеих формах. Новый текст проверяется на всех встроенных языках, вход из ссылки с адресом возврата сохраняет этот адрес. [Сценарии Chromium](tests/e2e/registration-guide.spec.js) · [Руководство](docs/modules/public-home.md#регистрация)

## Общая шапка и новый подвал

- [x] TOP1: Шапка главной после входа в каждую роль и у гостя сохраняет выравнивание на телефоне и настольном экране, включая длинные подписи.
  EVIDENCE: Локальный Chromium прошёл главную страницу гостя и трёх ролей на всех активных языках. При ширине 320 пикселей высота шапки работодателя уменьшилась со 149 до 57 пикселей, логотип помещается полностью.
- [x] TOP2: Порядок ссылок, права, выбор компании, счётчики, клавиатура и переходы работают в общем меню и мобильной панели.
  EVIDENCE: Браузерные сценарии проверили порядок и скрытие ссылок, меню аккаунта, переход к поиску кандидатов, выбор компании, разрешения, открытие и закрытие с клавиатуры.
- [x] JOURNAL2: Во всех группах журнальной страницы виден отступ заголовка от первой записи и больший интервал до следующей группы на телефоне и настольном экране.
  EVIDENCE: Замер всех видимых групп на рабочем сайте при ширине 320 и 1440 пикселей подтвердил 16 пикселей от заголовка до первого пункта, 12 между пунктами и 32 между группами.
- [x] JOURNAL1: Тематические пиктограммы отображаются в заголовках, фильтрах и записях рабочего журнала. Поиск и доступные названия сохраняются на узком экране.
  EVIDENCE: На рабочем сайте Chromium нашёл декоративные SVG у заголовков, фильтров и каждой записи. Поиск, очистка и восстановление фокуса прошли.

Приёмка проверяет общую шапку и подвал на сайте, во входе, приглашении, первоначальной настройке, на странице ошибки и в кабинетах. На узком экране доступны ссылки, переключение языка и литовский журнал. Рабочие панели сохраняют действующие права и навигацию. [Сценарии Chromium](tests/e2e/shared-navigation.spec.js) · [Руководство](docs/design-system/navigation.md)

## Обновление страницы контактов

Приёмка проверяет справочные переходы, счётчик сообщения, заполнение данных из аккаунта, сохранение черновика после ошибки и при смене языка, отправку и закрытую очередь администратора. [Сценарии Chromium](tests/e2e/contact-page.spec.js) · [Руководство](docs/modules/public-home.md#контакты-и-помощь)

## Лента обновлений работодателя

Приёмка проверяет чтение и пакетную отметку в обоих кабинетах, URL фильтров, уведомления выбранной компании, права всех ролей команды, клавиатуру и обработку ошибки. Группа `database` запускает тест миграций на заполненной SQLite с синтетическими записями. [Критерии](docs/execution/TASKS.md#notify-002) · [Результаты](docs/execution/TEST_RESULTS.md#приёмка-ленты-работодателя)

## Командное выполнение

- [x] EXEC1: Artisan, Composer и npm запускают один каталог разрешённых проверок. Неизвестный этап и конфликтующие профили отклоняются.
  EVIDENCE: Регрессии CLI и локальные сценарии подтвердили запуск по задаче, этапу и группе качества.
- [x] EXEC2: До записи тест проверяет реально загруженную конфигурацию Laravel, а после миграций проверяет SQLite.
  EVIDENCE: Неподготовленная схема и подмена базы, хранилища и кеша отклонены на новых фикстурах. Браузер использовал отдельную файловую SQLite.
- [x] EXEC3: Доступны коды выхода и диагностические метаданные. После прерывания можно прочитать результаты уже завершённых групп.
  EVIDENCE: Проверены атомарная запись, частичный отчёт, счётчики известных отказов и остановка по ошибке.
- [x] EXEC4: Географический предпросмотр одной страны откатывается, а повтор записи сохраняет ID и область страны.
  EVIDENCE: Полный этап `GEO-002` проверил манифест, публичный каталог и регрессии импорта.

[Профили и команды](docs/execution/COMMANDS.md) · [Прогоны](docs/execution/TEST_RESULTS.md#командный-протокол)

## Отдельная страница частых вопросов

Приёмка проверяет переходы с главной, из подвала, с контактов и прежнего адреса, весь стартовый набор вопросов и ответов на каждом встроенном языке, поиск и клавиатурное раскрытие. В кабинете проверяются выбор языка, изменение списка, закрытый черновик и публикация с действующими правами. [Браузерные проверки](tests/e2e/faq-page.spec.js) · [Управление](docs/modules/administrator.md#частые-вопросы)

## Локальная сборка Android (REL-006)

- [x] APK1: Gradle заново собирает установочный APK для локальной проверки.
  CHECK: android/gradlew -p android :app:assembleDebug --rerun-tasks
  EXPECT: BUILD SUCCESSFUL
  EVIDENCE: automatic-evidence=v1; definition-sha256=764fe49089bcc89a6717981fdfcba004912b4f32313f008887ba1baae2d42257; exit=0; EXPECT=matched; output-sha256=775ed1ce49762a0d7fcd6906fbaaef668953b04f6107456abfadd6773d103636; output-bytes=2516; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=6fdf4e4e8256/63 entries
- [x] APK2: Android SDK подтверждает подпись, выравнивание и идентификатор пакета.
  CHECK: "$ANDROID_HOME/build-tools/36.0.0/apksigner" verify android/app/build/outputs/apk/debug/app-debug.apk && "$ANDROID_HOME/build-tools/36.0.0/zipalign" -c 4 android/app/build/outputs/apk/debug/app-debug.apk && "$ANDROID_HOME/build-tools/36.0.0/aapt" dump badging android/app/build/outputs/apk/debug/app-debug.apk
  EXPECT: package: name='dev.prus.jobboard.debug'
  EVIDENCE: automatic-evidence=v1; definition-sha256=ffb2d7144631da69b47ecba70f98793ab4e53aeb8a21ad2b5b3c84a83b88f570; exit=0; EXPECT=matched; output-sha256=98b8b66a7c0bf361f5cfc3665eb40b82f583be899ae48c84dfe8c36ee3a7bfd4; output-bytes=742; shell=/bin/sh; cwd=/Users/a/Library/Application Support/EnvKit/projects/jobboard; path=6fdf4e4e8256/63 entries
- [x] APK3: Приложение устанавливается и открывается в эмуляторе Android.
  EVIDENCE: На новой фикстуре Android 15 `adb install` завершился успешно. Холодный запуск открыл `MainActivity`. WebView загрузил главную страницу JobBoard с поиском вакансий и меню.

## Международный профессиональный каталог (JOB-010)

На новой SQLite проверены полный системный посев, состав поставки ESCO, иерархии ISCO-08 и NACE, все заданные ветви, редакторские правки при повторе и прямые названия на активных языках. Laravel и Chromium проверили поиск профессии, запись вакансии и профиля, публичный HTML с JavaScript и без него, подбор, права и навигацию в административном каталоге. Версии, измеренные показатели и открытые результаты редакционной проверки приведены в [отчёте](docs/reports/professional-taxonomy-modernization.md).

## Общая рабочая база и полная публикация (REL-007, 13 декабря 2026 года)

Сборка Gradle, подпись, выравнивание APK и запуск на Android 15 проверены. Для тестовой установки используется отладочная подпись. Передача через `deploy.command` с полной загрузкой завершилась сверкой SHA-256 файлов, журнала миграций и системного заполнения. Контрольный план пуст. Chromium подтвердил доступ через подвал к опубликованному журналу на широком и мобильном экранах.

Исходные строки сайта сверены на хостинге до смены подключения. Сверка локальных данных учитывает языки, содержимое и ключи связанных записей. Секреты авторизации исключены. Повторное чтение с проверкой подлинности подтвердило закрытую очередь без выдачи прав. До удаления каждого рабочего файла SQLite сверены его идентичность, отсутствие сопутствующих файлов и SHA-256. После удаления проверены обе установки и одноразовый PHP-мост. Прямой порт MariaDB хостинга не предоставляет TLS.

Для повторной проверки используйте `./deploy.command --mysql-bridge verify`. Проверки схемы и очереди на синтетических данных выполняют `php tests/deployment/mysql-schema-test.php` и `php tests/deployment/mysql-review-test.php`. Они требуют отдельной локальной MariaDB с правом создавать тестовую базу. Подтверждены также проверки Laravel для поиска и метрик, тесты публикации, браузерный сценарий журнала и границы модулей. Общие `composer check:eloquent`, `composer check:raw-sql` и `composer check:database-architecture` останавливаются на ранее применённых миграциях. Изменённые файлы в их диагностике отсутствуют.

## Публикация портала и открытые вакансии (REL-008, 13 декабря 2026 года)

Перед выпуском применены `jobboard:testing:prepare` и `jobboard:testing:verify --fixture` для новой изолированной базы. Проверены импорт UŽT, прерывание выдачи, защита от дублей, срок и привязка LPK, защита данных при удалении демонстрационных записей. Сверены серверная разметка, поиск, кабинет, редактор справочника, перевод подписей и обновление формы. Запуски Playwright разделены из-за ограничения частоты запросов общей фикстуры. Проверки Chromium, WebKit на опубликованных страницах, Vitest, типов, стилей, доступных имён, навигации и сборки прошли. Проверены PHPStan изменённых классов, модульные границы и журнал. В тестах публикации пропущен сценарий отдельного изолированного MySQL. Общая рабочая MariaDB в роли тестовой базы не используется.

Полная установка через `deploy.command` сверила файлы, миграции, ключи и доступность HTTPS. SHA-256 скачанного APK совпал на обоих доменах. Сайт подтвердил успешное обновление UŽT и заполненные связи с профессиями через `--mysql-bridge uzt-status`. Ограничение автоматического доступа к оригиналу UŽT и диагностики архитектуры в исторических миграциях остаются открытыми. Состояние прав доступа, параметры команд и дата сверки данных описаны в разделе REL-008 руководства.

## Сверка публикации REL-009 и входа по ролям AUTH-003, 13 декабря 2026 года

На обоих HTTPS-адресах проверены прямой переход на `/login` и переход из меню. Панель справа от формы при ширине 1024 и 1440 пикселей и под ней на телефоне. Измеренные координаты совпадают. Для каждой роли подтверждены заполнение полей, вход в нужный кабинет и выход. В рабочей MariaDB демонстрационные аккаунты не появились. Проверка Laravel охватывает изоляцию и отказ в записи. В браузерной фикстуре используются синтетические данные для разметки, встроенные только в ответ тестового браузера. Доступ на других хостах не включается.

Выполнены `npm run test:e2e -- tests/e2e/login-roles.spec.js --project=chromium --project=webkit --workers=1`, `npm run check:types`, `npm run check:localization`, `npm run check:navigation-actions`, Vitest, сборка, тематические проверки Laravel и аудит SEO. При обращении к локальному HTTP-серверу Vite из HTTPS WebKit блокировал загрузку. Проверка повторена на собранных файлах с одинаковыми манифестами. При частых последовательных запросах в общем обходе сработало ограничение частоты. Повторный обход с соблюдением интервала прошёл.

Проверены выбор языка в шапке и подвале, региональные названия и действующие вакансии, сохранение фильтров без JavaScript, ввод дробных сумм и обе сортировки по всем страницам UŽT. Подтверждены загрузка подписанного APK и присутствие актуальных записей в журнале. Общие проверки архитектуры базы по-прежнему указывают на прежние миграции. Ссылку на оригинал UŽT проверили по номеру вакансии, автоматическое открытие внешней страницы ограничивает Cloudflare.
