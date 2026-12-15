<?php
/**
 * Settings Russian Lexicon Entries
 */

$_lang['area_tickets.main'] = 'Основные';
$_lang['area_tickets.section'] = 'Раздел тикетов';
$_lang['area_tickets.ticket'] = 'Тикет';
$_lang['area_tickets.comment'] = 'Комментарий';
$_lang['area_tickets.mail'] = 'Почтовые уведомления';
$_lang['area_tickets.rating'] = 'Рейтинг автора';

$_lang['setting_tickets.frontend_css'] = 'Стили фронтенда';
$_lang['setting_tickets.frontend_css_desc'] = 'Путь к файлу со стилями магазина. Если вы хотите использовать собственные стили - укажите путь к ним здесь, или очистите параметр и загрузите их вручную через шаблон сайта.';
$_lang['setting_tickets.frontend_js'] = 'Скрипты фронтенда';
$_lang['setting_tickets.frontend_js_desc'] = 'Путь к файлу со скриптами магазина. Если вы хотите использовать собственные скрипты - укажите путь к ним здесь, или очистите параметр и загрузите их вручную через шаблон сайта.';

$_lang['setting_tickets.date_format'] = 'Формат даты';
$_lang['setting_tickets.date_format_desc'] = 'Формат вывода даты в оформлении тикетов.';
$_lang['setting_tickets.default_template'] = 'Шаблон для новых тикетов';
$_lang['setting_tickets.default_template_desc'] = 'Шаблон "по умолчанию" для новых тикетов. Используется и в административной части, и при создании тикета на фронтенде.';
$_lang['setting_tickets.ticket_isfolder_force'] = 'Все тикеты - контейнеры';
$_lang['setting_tickets.ticket_isfolder_force_desc'] = 'Обязательное указание параметра "isfolder" у тикетов';
$_lang['setting_tickets.ticket_hidemenu_force'] = 'Не показывать тикеты в меню';
$_lang['setting_tickets.ticket_hidemenu_force_desc'] = 'Обязательное указание параметра "hidemenu" у тикетов';
$_lang['setting_tickets.ticket_show_in_tree_default'] = 'Показывать в дереве по умолчанию';
$_lang['setting_tickets.ticket_show_in_tree_default_desc'] = 'Включите эту опцию, чтобы все создаваемые тикеты были видны в дереве ресурсов.';
$_lang['setting_tickets.section_content_default']  = 'Содержимое секций тикетов по умолчанию';
$_lang['setting_tickets.section_content_default_desc'] = 'Контент новой секции тикетов. По умолчанию поле пустое.';

$_lang['setting_tickets.enable_editor'] = 'Встроенный редактор (TicketsEditor)';
$_lang['setting_tickets.enable_editor_desc'] = 'Эта настройка включает встроенный vanilla-редактор на фронтенде для удобной работы с тикетами и комментариями.';
$_lang['setting_tickets.editor_config.ticket'] = 'Настройки редактора тикетов';
$_lang['setting_tickets.editor_config.ticket_desc'] = 'Массив в JSON для встроенного редактора (подмножество markupSet: openWith/closeWith, multiline, blockWith, replaceWith с промптами [![label:!:default]!], горячие клавиши key, onTab).';
$_lang['setting_tickets.editor_config.comment'] = 'Настройки редактора комментариев';
$_lang['setting_tickets.editor_config.comment_desc'] = 'Массив в JSON для встроенного редактора (подмножество markupSet: openWith/closeWith, multiline, blockWith, replaceWith с промптами [![label:!:default]!], горячие клавиши key, onTab).';

$_lang['setting_tickets.disable_jevix_default'] = 'Отключать Jevix по умолчанию';
$_lang['setting_tickets.disable_jevix_default_desc'] = 'Эта настройка включает или отключает параметр "Отключить Jevix" по умолчанию у новых тикетов.';
$_lang['setting_tickets.process_tags_default'] = 'Выполнять теги по умолчанию';
$_lang['setting_tickets.process_tags_default_desc'] = 'Эта настройка включает или отключает параметр "Выполнять теги MODX" по умолчанию у новых тикетов.';
$_lang['setting_tickets.private_ticket_page'] = 'Редирект с приватных тикетов';
$_lang['setting_tickets.private_ticket_page_desc'] = 'Id существующего ресурса MODX, на который отправлять пользователя, если у него недостаточно прав для просмотра приватного тикета.';
$_lang['setting_tickets.unpublished_ticket_page'] = 'Страница неопубликованных тикетов';
$_lang['setting_tickets.unpublished_ticket_page_desc'] = 'Id существующего ресурса MODX, которая будет показана при запросе неопубликованного тикета.';
$_lang['setting_tickets.ticket_max_cut'] = 'Максимальный размер текста без сut';
$_lang['setting_tickets.ticket_max_cut_desc'] = 'Максимальное количество символов без тегов, которые можно сохранить без тега cut.';


$_lang['setting_tickets.snippet_prepare_comment'] = 'Сниппет обработки комментария';
$_lang['setting_tickets.snippet_prepare_comment_desc'] = 'Специальный сниппет, который будет обрабатывать комментарий. Перекрывает обработку по умолчанию и вызывается прямо в классе "Tickets", соответственно, ему доступны все методы и переменные этого класса.';
$_lang['setting_tickets.comment_edit_time'] = 'Время редактирования';
$_lang['setting_tickets.comment_edit_time_desc'] = 'Время в секундах, в течении которого можно редактировать свой комментарий.';
$_lang['setting_tickets.clear_cache_on_comment_save'] = 'Очищать кэш при комментировании';
$_lang['setting_tickets.clear_cache_on_comment_save_desc'] = 'Эта настройка включает очистку кэша тикета при действии с комментариями (создание\редактирование\удалении). Нужна только если вы вызываете сниппет "TicketComments" кэширвоанным.';

$_lang['setting_tickets.mail_from'] = 'Ящик исходящей почты';
$_lang['setting_tickets.mail_from_desc'] = 'Адрес для отправки почтовых уведомлений. Если не заполнен - будет использована настройка "emailsender".';
$_lang['setting_tickets.mail_from_name'] = 'Имя отправителя';
$_lang['setting_tickets.mail_from_name_desc'] = 'Имя, от которого будут отправлены все уведомления. Если не заполнен - будет использована настройка "site_name".';
$_lang['setting_tickets.mail_queue'] = 'Очередь сообщений';
$_lang['setting_tickets.mail_queue_desc'] = 'Нужно ли использовать очередь сообщений, или отправлять все письма сразу? Если вы активируете эту опцию, то вам нужно добавить в cron файл "/core/components/tickets/cron/mail_queue.php"';
$_lang['setting_tickets.mail_bcc'] = 'Уведомлять администраторов';
$_lang['setting_tickets.mail_bcc_desc'] = 'Укажите через запятую список <b>id</b> администраторов, которым нужно отправлять сообщения о новых тикетах и комментариях.';
$_lang['setting_tickets.mail_bcc_level'] = 'Уровень уведомления администраторов';
$_lang['setting_tickets.mail_bcc_level_desc'] = 'Возможны 3 уровня уведомлений администраторов: 0 - отключено, 1 - отправлять только сообщения о новых тикетах, 2 - тикеты + комментарии. Рекомендуемый уровень - 2. По умолчанию BCC — id 1 (админ).';

$_lang['setting_tickets.count_guests'] = 'Считать просмотры страниц гостями';
$_lang['setting_tickets.count_guests_desc'] = 'При включении этого параметра учитываются просмотры страниц всеми посетителями сайта, а не только авторизованными. Имейте в виду, что при таком подходе счетчик просмотров довольно легко накрутить.';

$_lang['setting_tickets.max_files_upload'] = 'Ограничение по количеству загружаемых файлов';
$_lang['setting_tickets.max_files_upload_desc'] = 'Указать максимальное количество файлов, которые пользователь может прикрепить к тикету. 0 - без ограничений.';

$_lang['setting_tickets.section_id_as_alias'] = 'Id раздела как псевдоним';
$_lang['setting_tickets.section_id_as_alias_desc'] = 'Если включено, у нового раздела псевдонимом становится его id, а не сгенерированное имя.';
$_lang['setting_tickets.ticket_id_as_alias'] = 'Id тикета как псевдоним';
$_lang['setting_tickets.ticket_id_as_alias_desc'] = 'Эту настройку нужно создать вручную. Если ключ существует, новые разделы переходят на старый шаблон адреса: %id или %alias, затем / при включённом tickets.ticket_isfolder_force, иначе %ext.';

$_lang['setting_mgr_tree_icon_ticket'] = 'Иконка тикета';
$_lang['setting_mgr_tree_icon_ticket_desc'] = 'Иконка оформления тикета в дереве ресурсов.';
$_lang['setting_mgr_tree_icon_ticketssection'] = 'Иконка секции тикетов';
$_lang['setting_mgr_tree_icon_ticketssection_desc'] = 'Иконка оформления секции с тикетами в дереве ресурсов.';

$_lang['setting_tickets.source_default'] = 'Источник медиа для тикетов';
$_lang['setting_tickets.source_default_desc'] = 'Выберите источник медиа, который будет использован по умолчанию для загрузки файлов тикетов.';

$_lang['tickets.source_thumbnails_desc'] = 'Закодированный в JSON массив с параметрами генерации уменьшенной копии изображения.';
$_lang['tickets.source_maxUploadWidth_desc'] = 'Максимальная ширина изображения для загрузки. Всё, что больше, будет ужато до этого значения.';
$_lang['tickets.source_maxUploadHeight_desc'] = 'Максимальная высота изображения для загрузки. Всё, что больше, будет ужато до этого значения.';
$_lang['tickets.source_maxUploadSize_desc'] = 'Максимальный размер загружаемых изображений (в байтах).';
$_lang['tickets.source_imageNameType_desc'] = 'Этот параметр указывает, как нужно переименовать файл при загрузке. Hash - это генерация уникального имени, в зависимости от содержимого файла. Friendly - генерация имени по алгоритму дружественных url страниц сайта (они управляются системными настройками).';

$_lang['setting_tickets.auto_introtext'] = 'Автозаполнение аннотации тикета';
$_lang['setting_tickets.auto_introtext_desc'] = 'Если включено, пустая аннотация заполняется из контента тикета (текст до &lt;cut/&gt; или весь контент).';
$_lang['setting_tickets.autocut_text_length'] = 'Длина автообрезки аннотации';
$_lang['setting_tickets.autocut_text_length_desc'] = 'Работает вместе с tickets.auto_introtext. Если в тексте нет тега &lt;cut/&gt;, пустая аннотация заполняется первыми N символами текста, а тикет с фронта длиннее tickets.ticket_max_cut сохраняется без требования cut. 0 оставляет тег cut обязательным.';

$_lang['setting_tickets.rating_ticket_default'] = 'Баллы за тикет';
$_lang['setting_tickets.rating_ticket_default_desc'] = 'Сколько баллов автор получает за новый тикет. По умолчанию 10.';
$_lang['setting_tickets.rating_comment_default'] = 'Баллы за комментарий';
$_lang['setting_tickets.rating_comment_default_desc'] = 'Баллы за новый комментарий. По умолчанию 1.';
$_lang['setting_tickets.rating_view_default'] = 'Баллы за просмотр';
$_lang['setting_tickets.rating_view_default_desc'] = 'Баллы за просмотр тикета. По умолчанию 0.1.';
$_lang['setting_tickets.rating_vote_ticket_default'] = 'Баллы за голос за тикет';
$_lang['setting_tickets.rating_vote_ticket_default_desc'] = 'Баллы автору, когда тикету ставят голос. По умолчанию 1.';
$_lang['setting_tickets.rating_vote_comment_default'] = 'Баллы за голос за комментарий';
$_lang['setting_tickets.rating_vote_comment_default_desc'] = 'Баллы автору, когда комментарию ставят голос. По умолчанию 0.2.';
$_lang['setting_tickets.rating_star_ticket_default'] = 'Баллы за избранный тикет';
$_lang['setting_tickets.rating_star_ticket_default_desc'] = 'Баллы автору, когда тикет добавляют в избранное. По умолчанию 3.';
$_lang['setting_tickets.rating_star_comment_default'] = 'Баллы за избранный комментарий';
$_lang['setting_tickets.rating_star_comment_default_desc'] = 'Баллы автору, когда комментарий добавляют в избранное. По умолчанию 0.6.';
