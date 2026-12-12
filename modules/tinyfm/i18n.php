<?php
// Module strings for the file manager page (TFM translation.json is upstream, not edited).
// Key => text; English is the fallback for other languages.
if (!defined('APP_TITLE')) {
    http_response_code(403);
    exit;
}

return array(
    'en' => array(
        'clip_copy' => 'To clipboard',
        'clip_cut' => 'Cut',
        'clip_paste' => 'Paste here',
        'clip_move' => 'Move here',
        'clip_clear' => 'Clear',
        'clip_info' => 'Clipboard: %d item(s) from %s',
        'clip_info_cut' => 'Cut: %d item(s) from %s',
        'clip_added' => 'Added to clipboard: %d',
        'clip_copied' => 'Pasted',
        'clip_copied_err' => 'Paste finished with errors',
        'clip_moved' => 'Moved',
        'clip_moved_err' => 'Move finished with errors',
        'clip_renamed' => 'Name already taken, saved as: %s',
        'clip_into_self' => 'A folder cannot be pasted into itself: %s',
        'clip_missing' => 'Not found: %s',
        'clip_admin' => 'Paste outside the MajorDoMo folder is for administrators only',
        'copy_to_hint' => 'pick from the list or type a path',
        'xfer_admin' => 'Copying to another drive is for administrators only',
    ),
    'ru' => array(
        'clip_copy' => 'В буфер',
        'clip_cut' => 'Вырезать',
        'clip_paste' => 'Вставить сюда',
        'clip_move' => 'Переместить сюда',
        'clip_clear' => 'Очистить',
        'clip_info' => 'В буфере: %d (из %s)',
        'clip_info_cut' => 'Вырезано: %d (из %s)',
        'clip_added' => 'Добавлено в буфер: %d',
        'clip_copied' => 'Вставлено',
        'clip_copied_err' => 'Вставка завершилась с ошибками',
        'clip_moved' => 'Перемещено',
        'clip_moved_err' => 'Перемещение завершилось с ошибками',
        'clip_renamed' => 'Имя занято, сохранено как: %s',
        'clip_into_self' => 'Нельзя вставить папку саму в себя: %s',
        'clip_missing' => 'Не найдено: %s',
        'clip_admin' => 'Вставка вне папки MajorDoMo доступна только администраторам',
        'copy_to_hint' => 'выберите из списка или введите путь',
        'xfer_admin' => 'Копирование на другой диск доступно только администраторам',
    ),
);
