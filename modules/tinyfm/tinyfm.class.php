<?php
/**
 * Tiny File Manager для MajorDoMo
 *
 * Оболочка над Tiny File Manager (https://github.com/prasathmani/tinyfilemanager).
 * В tinyfilemanager.php — только правка скорости fm_get_size(); интеграция — через
 * его внешний config.php (modules/tinyfm/config.php), который пускает только
 * авторизованных в панели управления MajorDoMo.
 *
 * @package MajorDoMo
 * @version 1.0
 */
class tinyfm extends module
{
    // В lib/module.class.php не объявлены — без этого PHP 8.2+ даёт E_DEPRECATED
    var $title;
    var $module_category;

    // Основные библиотеки (bootstrap, jquery, font-awesome, dropzone, datatables,
    // highlight.js) входят в модуль: modules/tinyfm/assets/ — всё работает и офлайн.
    // Дополнительные (редактор ace, все темы подсветки) — cms/tinyfm/assets-extra/ (вне папки
    // модуля: Маркет при удалении/переустановке стирает modules/tinyfm целиком), скачиваются
    // из npm кнопкой в настройках (assets_install.php); без них ace грузится с CDN.
    // Прежнее место modules/tinyfm/assets-extra/ читается как запасное и переносится в cms/.
    // Зеркало npm можно задать в htdocs/config.php: Define('TINYFM_NPM_REGISTRY', 'https://...');
    const ASSETS_MARKER = 'assets-extra/ace/ace.js';

    function __construct()
    {
        $this->name = "tinyfm";
        $this->title = "Tiny File Manager";
        $this->module_category = "<#LANG_SECTION_APPLICATIONS#>";
        $this->checkInstalled();
    }

    function saveParams($data = 1)
    {
        $p = array();
        if (isset($this->view_mode)) {
            $p["view_mode"] = $this->view_mode;
        }
        if (isset($this->mode)) {
            $p["mode"] = $this->mode;
        }
        return parent::saveParams($p);
    }

    function getParams()
    {
        global $mode;
        global $view_mode;
        if (isset($mode)) {
            $this->mode = $mode;
        }
        if (isset($view_mode)) {
            $this->view_mode = $view_mode;
        }
    }

    function run()
    {
        $out = array();
        if ($this->action == 'admin') {
            $this->admin($out);
        } else {
            $this->usual($out);
        }
        if (isset($this->owner->action)) {
            $out['PARENT_ACTION'] = $this->owner->action;
        }
        if (isset($this->owner->name)) {
            $out['PARENT_NAME'] = $this->owner->name;
        }
        $out['VIEW_MODE'] = isset($this->view_mode) ? $this->view_mode : '';
        $out['MODE'] = isset($this->mode) ? $this->mode : '';
        $out['ACTION'] = $this->action;
        $this->data = $out;
        $p = new parser(DIR_TEMPLATES . $this->name . "/" . $this->name . ".html", $this->data, $this);
        $this->result = $p->result;
    }

    /**
     * Панель управления: настройки + iframe с файловым менеджером
     */
    function admin(&$out)
    {
        global $session;

        // Повторяем проверку panel.class.php: admin() должен выдавать доступ
        // только авторизованному администратору (или если панель открыта,
        // т.к. в системе нет ни одного пользователя с IS_ADMIN=1).
        $authorized = !empty($session->data['AUTHORIZED']);
        $open_panel = 0;
        if (!$authorized) {
            $open_panel = $this->noAdminUsers() ? 1 : 0;
        }
        if (!$authorized && !$open_panel) {
            $out['ACCESS_DENIED'] = 1;
            return;
        }

        $this->getConfig();
        if (!is_array($this->config)) {
            $this->config = array();
        }
        $this->migrateExtra();

        if ($this->view_mode == 'assets' && $this->mode == 'download') {
            $this->installAssets();
            // фоновое скачивание идёт — страница покажет журнал; иначе (уже закончилось
            // в этом запросе или не запустилось) — сразу итог
            $this->redirect($this->assetsStatus()['status'] === 'running'
                ? "?view_mode=settings" : "?view_mode=settings&assets_done=1");
        }

        if ($this->view_mode == 'settings' && $this->mode == 'update') {
            $root = gr('root_path');
            $root = is_string($root) ? $this->normalizeRoot($root) : '';
            if ($root !== '' && !is_dir($root)) {
                $out['ERR_ROOT'] = 1;
                $out['ROOT_PATH'] = htmlspecialchars($root);
            } else {
                $this->config['ROOT_PATH'] = $root;
                $this->config['READONLY'] = gr('readonly', 'int') ? 1 : 0;
                $this->config['ADMIN_ONLY'] = gr('admin_only', 'int') ? 1 : 0;
                $this->config['THEME_SYNC'] = gr('theme_sync', 'int') ? 1 : 0;
                $this->config['LANG_SYNC'] = gr('lang_sync', 'int') ? 1 : 0;
                // Темы: пусто = автоматически; иначе только из известных списков
                $ace = gr('ace_theme');
                $this->config['ACE_THEME'] = (is_string($ace) && isset($this->aceThemes()[$ace])) ? $ace : '';
                $hljs = gr('hljs_theme');
                $this->config['HLJS_THEME'] = (is_string($hljs) && in_array($hljs, $this->hljsThemes(), true)) ? $hljs : '';
                $this->saveConfig();
                $this->redirect("?ok=1");
            }
        }

        $root_cfg = isset($this->config['ROOT_PATH']) ? (string)$this->config['ROOT_PATH'] : '';

        if (!isset($out['ROOT_PATH'])) {
            $out['ROOT_PATH'] = htmlspecialchars($root_cfg);
        }
        $out['ROOT_DEFAULT'] = htmlspecialchars(rtrim(ROOT, '/'));
        $out['READONLY'] = !empty($this->config['READONLY']) ? 1 : 0;
        $out['ADMIN_ONLY'] = $this->isAdminOnly() ? 1 : 0;
        $out['THEME_SYNC'] = $this->isThemeSync() ? 1 : 0;
        $out['LANG_SYNC'] = $this->isLangSync() ? 1 : 0;

        // Списки тем для настроек
        $ace_cur = isset($this->config['ACE_THEME']) ? (string)$this->config['ACE_THEME'] : '';
        $out['ACE_LIGHT'] = array();
        $out['ACE_DARK'] = array();
        foreach ($this->aceThemes() as $name => $item) {
            $out[$item[1] ? 'ACE_DARK' : 'ACE_LIGHT'][] = array(
                'VALUE' => $name, 'TITLE' => $item[0], 'SELECTED' => $name === $ace_cur ? 1 : 0,
            );
        }
        $hljs_cur = isset($this->config['HLJS_THEME']) ? (string)$this->config['HLJS_THEME'] : '';
        $out['HLJS_THEMES'] = array();
        foreach ($this->hljsThemes() as $name) {
            $out['HLJS_THEMES'][] = array('VALUE' => $name, 'TITLE' => $name, 'SELECTED' => $name === $hljs_cur ? 1 : 0);
        }
        if (gr('ok')) {
            $out['OK'] = 1;
        }
        $out['ASSETS_LOCAL'] = $this->assetsInstalled() ? 1 : 0;
        // Журнал скачивания библиотек: состояние и последние строки
        $st = $this->assetsStatus();
        $out['ASSETS_STATE'] = $st['status'];
        $out['ASSETS_LOG'] = htmlspecialchars($st['log']);
        $out['ASSETS_TIME'] = $st['time'];
        if (gr('assets_done')) {
            if ($st['status'] === 'ok') {
                $out['ASSETS_OK'] = 1;
            } elseif ($st['status'] === 'error') {
                $out['ASSETS_ERR'] = htmlspecialchars($st['error']);
            }
        }

        // Быстрая смена корня (диска) над окном менеджера: только на эту сессию, только из
        // списка rootCandidates(); пусто — корень из настроек.
        $roots = $this->rootCandidates();
        $switch = gr('root_switch');
        if (is_string($switch) && gr('root_set')) {
            if ($switch === '') {
                unset($session->data['TINYFM_ROOT']);
            } elseif (isset($roots[$switch])) {
                $session->data['TINYFM_ROOT'] = $switch;
            }
            $this->redirect("?");
        }
        $override = isset($session->data['TINYFM_ROOT']) ? (string)$session->data['TINYFM_ROOT'] : '';
        $out['ROOTS'] = array();
        foreach ($roots as $path => $title) {
            $out['ROOTS'][] = array(
                'PATH' => htmlspecialchars($path),
                'TITLE' => htmlspecialchars($title),
                'LABEL' => htmlspecialchars($title === $path ? $path : $title . ' — ' . $path),
                'SELECTED' => $path === $override ? 1 : 0,
            );
        }
        $out['ROOT_CFG_SHOW'] = htmlspecialchars($root_cfg !== '' ? $root_cfg : rtrim(ROOT, '/'));

        // Пропуск для config.php файлового менеджера. Хранится в сессии MajorDoMo
        // и снимается вместе с ней (выход из панели удаляет AUTHORIZED).
        $this->issuePass('admin', '', $open_panel, 'panel');

        $out['FM_URL'] = ROOTHTML . 'modules/' . $this->name . '/tinyfilemanager.php';
    }

    /**
     * Фронтенд: «Приложения» → /apps/tinyfm.html
     * Доступ: администратор всегда; остальные пользователи — только если
     * в настройках снята галочка «Только для администраторов».
     */
    function usual(&$out)
    {
        global $session;

        $this->getConfig();
        if (!is_array($this->config)) {
            $this->config = array();
        }
        $admin_only = $this->isAdminOnly();

        $username = (isset($session->data['SITE_USERNAME']) && is_string($session->data['SITE_USERNAME']))
            ? $session->data['SITE_USERNAME'] : '';
        $user = array();
        if ($username !== '') {
            $user = SQLSelectOne("SELECT ID, USERNAME, IS_ADMIN FROM users WHERE USERNAME='" . DBSafe($username) . "'");
        }

        if (!empty($session->data['AUTHORIZED'])) {
            // Вошёл в панель — те же права, что из панели
            $this->issuePass('admin', '', 0, 'front');
        } elseif ($this->noAdminUsers()) {
            // Панель открыта всем (нет ни одного администратора) — как panel.class.php
            $this->issuePass('admin', '', 1, 'front');
        } elseif (!empty($user['ID']) && (!empty($user['IS_ADMIN']) || !$admin_only)) {
            // Права пользователя config.php перепроверяет по БД на каждом запросе
            $this->issuePass('user', $user['USERNAME'], 0, 'front', !empty($user['IS_ADMIN']));
        } else {
            $out['ACCESS_DENIED'] = 1;
            $out['ADMIN_ONLY'] = $admin_only ? 1 : 0;
            if (isset($session->data['TINYFM'])) {
                unset($session->data['TINYFM']);
            }
            return;
        }

        $out['READONLY'] = !empty($this->config['READONLY']) ? 1 : 0;
        $out['FM_URL'] = ROOTHTML . 'modules/' . $this->name . '/tinyfilemanager.php';
    }

    /**
     * «Только для администраторов» — включено, пока явно не выключено.
     */
    function isAdminOnly()
    {
        return !is_array($this->config) || !isset($this->config['ADMIN_ONLY']) || !empty($this->config['ADMIN_ONLY']);
    }

    /**
     * «Тема как в MajorDoMo» — включено, пока явно не выключено.
     */
    function isThemeSync()
    {
        return !is_array($this->config) || !isset($this->config['THEME_SYNC']) || !empty($this->config['THEME_SYNC']);
    }

    /**
     * «Язык как в MajorDoMo» — включено, пока явно не выключено.
     */
    function isLangSync()
    {
        return !is_array($this->config) || !isset($this->config['LANG_SYNC']) || !empty($this->config['LANG_SYNC']);
    }

    /**
     * Темы редактора ace — тот же список, что в меню редактора Tiny File Manager 2.6.
     * name => array(название, тёмная)
     */
    function aceThemes()
    {
        $light = array(
            'chrome' => 'Chrome', 'clouds' => 'Clouds', 'crimson_editor' => 'Crimson Editor', 'dawn' => 'Dawn',
            'dreamweaver' => 'Dreamweaver', 'eclipse' => 'Eclipse', 'github' => 'GitHub', 'iplastic' => 'IPlastic',
            'solarized_light' => 'Solarized Light', 'textmate' => 'TextMate', 'tomorrow' => 'Tomorrow',
            'xcode' => 'XCode', 'kuroir' => 'Kuroir', 'katzenmilch' => 'KatzenMilch', 'sqlserver' => 'SQL Server',
        );
        $dark = array(
            'ambiance' => 'Ambiance', 'chaos' => 'Chaos', 'clouds_midnight' => 'Clouds Midnight', 'dracula' => 'Dracula',
            'cobalt' => 'Cobalt', 'gruvbox' => 'Gruvbox', 'gob' => 'Green on Black', 'idle_fingers' => 'idle Fingers',
            'kr_theme' => 'krTheme', 'merbivore' => 'Merbivore', 'merbivore_soft' => 'Merbivore Soft',
            'mono_industrial' => 'Mono Industrial', 'monokai' => 'Monokai', 'pastel_on_dark' => 'Pastel on dark',
            'solarized_dark' => 'Solarized Dark', 'terminal' => 'Terminal', 'tomorrow_night' => 'Tomorrow Night',
            'tomorrow_night_blue' => 'Tomorrow Night Blue', 'tomorrow_night_bright' => 'Tomorrow Night Bright',
            'tomorrow_night_eighties' => 'Tomorrow Night 80s', 'twilight' => 'Twilight', 'vibrant_ink' => 'Vibrant Ink',
        );
        $res = array();
        foreach ($light as $k => $v) {
            $res[$k] = array($v, 0);
        }
        foreach ($dark as $k => $v) {
            $res[$k] = array($v, 1);
        }
        return $res;
    }

    /**
     * Темы подсветки highlight.js, которые есть на диске: встроенные (assets/) и
     * дополнительные (cms/tinyfm/assets-extra/ или прежнее место, в т.ч. base16/…).
     * Имя — без «.min.css».
     */
    function hljsThemes()
    {
        $res = array();
        foreach (array(DIR_MODULES . $this->name . '/assets', $this->extraDir(), $this->extraDir(true)) as $dir) {
            $base = $dir . '/highlight/styles/';
            foreach (array('', 'base16/') as $sub) {
                foreach ((array)glob($base . $sub . '*.min.css') as $file) {
                    if (is_string($file) && $file !== '') {
                        $res[] = $sub . basename($file, '.min.css');
                    }
                }
            }
        }
        $res = array_values(array_unique($res));
        sort($res);
        return $res;
    }

    /**
     * Нет ни одного пользователя с IS_ADMIN=1 — панель MajorDoMo открыта всем.
     */
    function noAdminUsers()
    {
        $tmp = SQLSelectOne("SELECT ID FROM users WHERE IS_ADMIN=1");
        return empty($tmp['ID']);
    }

    /**
     * Пропуск в сессии MajorDoMo для modules/tinyfm/config.php
     * MODE 'admin' — проверяется по AUTHORIZED (или OPEN_PANEL);
     * MODE 'user'  — по SITE_USERNAME и БД (users, настройка ADMIN_ONLY).
     * THEME_SRC 'panel' — тема панели: SETTINGS_THEME + cookie "theme" (common_header.html);
     * THEME_SRC 'front' — тема фронтенда: THEME (application.class.php) или SETTINGS_THEME.
     */
    function issuePass($mode, $username, $open_panel, $theme_src = 'panel', $is_admin = true)
    {
        global $session;
        // Корень: из настроек; администратору панели — с учётом быстрой смены (TINYFM_ROOT);
        // не администратору — только внутри папки MajorDoMo (config.php перепроверяет по БД).
        $root = isset($this->config['ROOT_PATH']) ? (string)$this->config['ROOT_PATH'] : '';
        if ($mode === 'admin' && !empty($session->data['TINYFM_ROOT']) && is_string($session->data['TINYFM_ROOT'])) {
            $root = $session->data['TINYFM_ROOT'];
        }
        if ($root === '' || !is_dir($root) || (!$is_admin && !$this->isInsideMjd($root))) {
            $root = rtrim(ROOT, '/');
        }
        $site_theme = defined('SETTINGS_THEME') ? (string)SETTINGS_THEME : '';
        // MajorDoMo with MJ_THEME (light/dark/auto, panel_theme cookie): config.php resolves it
        // per request; older versions: layout THEME for the front end
        $theme_mj = defined('MJ_THEME');
        if (!$theme_mj && $theme_src === 'front' && defined('THEME')) {
            $site_theme = (string)THEME;
        }
        $session->data['TINYFM'] = array(
            'MODE' => $mode,
            'USER' => (string)$username,
            'ROOT' => $root,
            'READONLY' => !empty($this->config['READONLY']) ? 1 : 0,
            'TZ' => date_default_timezone_get(),
            'OPEN_PANEL' => $open_panel ? 1 : 0,
            'THEME_SYNC' => $this->isThemeSync() ? 1 : 0,
            'THEME_SRC' => $theme_src === 'front' ? 'front' : 'panel',
            'THEME' => $site_theme,
            'THEME_MJ' => $theme_mj ? 1 : 0,
            'LANG_SYNC' => $this->isLangSync() ? 1 : 0,
            'LANG' => defined('SETTINGS_SITE_LANGUAGE') ? (string)SETTINGS_SITE_LANGUAGE : '',
            'ACE_THEME' => isset($this->config['ACE_THEME']) ? (string)$this->config['ACE_THEME'] : '',
            'HLJS_THEME' => isset($this->config['HLJS_THEME']) ? (string)$this->config['HLJS_THEME'] : '',
            'TS' => time(),
        );
        // Roots for the clipboard / copy-dialog hints (path => title), admins only
        if ($is_admin) {
            $session->data['TINYFM']['ROOTS'] = $this->rootCandidates();
        }
    }

    /**
     * Нормализация корня из настроек: «/», «C:», «C:\\», «C:/» — корень диска («/», «C:/»);
     * остальное — без завершающего разделителя. На Windows «\\» → «/».
     */
    function normalizeRoot($root)
    {
        $root = trim((string)$root);
        if ($root === '') {
            return '';
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $root = str_replace('\\', '/', $root);
        }
        if (preg_match('#^([A-Za-z]):[/\\\\]?$#', $root, $m)) {
            return strtoupper($m[1]) . ':/';
        }
        if (preg_match('#^/+$#', $root)) {
            return '/';
        }
        return rtrim($root, '/');
    }

    /**
     * Папка внутри папки MajorDoMo (или она сама)
     */
    function isInsideMjd($path)
    {
        $p = realpath($path);
        $r = realpath(ROOT);
        if ($p === false || $r === false) {
            return false;
        }
        $norm = function ($x) {
            $x = rtrim(str_replace('\\', '/', $x), '/') . '/';
            return DIRECTORY_SEPARATOR === '\\' ? strtolower($x) : $x;
        };
        return strpos($norm($p), $norm($r)) === 0;
    }

    /**
     * Варианты корня для подсказок в настройках и быстрой смены: только существующие и
     * доступные на чтение папки этого сервера. Путь => подпись.
     * Список кэшируется в сессии на 10 минут: на Windows опрос дисков C:–Z: может
     * подтормаживать (отключённые сетевые диски).
     */
    function rootCandidates()
    {
        global $session;
        $cache = isset($session->data['TINYFM_ROOTS']) ? $session->data['TINYFM_ROOTS'] : null;
        if (is_array($cache) && isset($cache['TS'], $cache['LIST']) && is_array($cache['LIST'])
            && time() - (int)$cache['TS'] < 600) {
            return $cache['LIST'];
        }
        $win = DIRECTORY_SEPARATOR === '\\';
        $mjd = rtrim(str_replace('\\', '/', ROOT), '/');
        $items = array(array($mjd, 'MajorDoMo'));
        if ($win) {
            foreach (range('C', 'Z') as $letter) {
                $items[] = array($letter . ':/', 'Диск ' . $letter . ':');
            }
        } else {
            $items[] = array('/', 'Корень диска');
            // Removable/attached disks only: /media/<x>[/<y>], /run/media/<user>/<x>, /mnt/<x>,
            // SD card /storage/XXXX-XXXX, Synology /volumeN
            $mounts = @file('/proc/mounts', FILE_IGNORE_NEW_LINES);
            if (is_array($mounts)) {
                foreach ($mounts as $line) {
                    $f = explode(' ', $line);
                    if (!isset($f[1])) {
                        continue;
                    }
                    $mp = str_replace(array('\\040', '\\011'), array(' ', "\t"), $f[1]);
                    if (preg_match('#^(/media/[^/]+(/[^/]+)?|/run/media/[^/]+/[^/]+|/mnt/[^/]+|/storage/[0-9A-F]{4}-[0-9A-F]{4}|/volume\d+)$#i', $mp)) {
                        $items[] = array($mp, 'Диск');
                    }
                }
            }
            $items[] = array('/var/www/html', 'Веб-корень');
            $items[] = array('/storage/emulated/0', 'Android: общая память');
            $items[] = array('/data/data/com.termux/files', 'Termux');
        }
        $home = getenv($win ? 'USERPROFILE' : 'HOME');
        if (is_string($home) && $home !== '') {
            $items[] = array(str_replace('\\', '/', $home), 'Домашняя папка');
        }
        $list = array();
        $seen = array();
        foreach ($items as $item) {
            list($path, $title) = $item;
            if (!@is_dir($path) || !@is_readable($path)) {
                continue;
            }
            $real = @realpath($path);
            $key = $real !== false ? str_replace('\\', '/', $real) : $path;
            if ($win) {
                $key = strtolower($key);
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = 1;
            $list[$path] = $title;
        }
        $session->data['TINYFM_ROOTS'] = array('TS' => time(), 'LIST' => $list);
        return $list;
    }

    function assetsInstalled()
    {
        return is_file($this->extraDir() . '/ace/ace.js') || is_file($this->extraDir(true) . '/ace/ace.js');
    }

    /**
     * Папка дополнительных библиотек: cms/tinyfm/assets-extra ($legacy — прежнее место в модуле)
     */
    function extraDir($legacy = false)
    {
        return $legacy ? DIR_MODULES . $this->name . '/assets-extra' : ROOT . 'cms/tinyfm/assets-extra';
    }

    /**
     * Перенос библиотек, скачанных прежней версией модуля, из modules/tinyfm/ в cms/tinyfm/.
     * Если перенести не удалось — они читаются и с прежнего места.
     */
    function migrateExtra()
    {
        $old = $this->extraDir(true);
        $new = $this->extraDir();
        if (!is_dir($old) || is_dir($new)) {
            return;
        }
        if (!is_dir(dirname($new))) {
            @mkdir(dirname($new), 0777, true);
        }
        @rename($old, $new);
    }

    /**
     * Состояние скачивания: status ('' | running | ok | error), log (последние строки),
     * time (когда), error. «running» без записей в журнале дольше 6 минут — прервано
     * (curl ждёт не дольше 5 минут на пакет).
     */
    function assetsStatus()
    {
        require_once DIR_MODULES . $this->name . '/assets_install.php';
        $dir = tinyfm_assets_status_dir(ROOT . 'cms/cached');
        clearstatcache();
        $res = array('status' => '', 'log' => '', 'time' => '', 'error' => '');
        $state = @json_decode((string)@file_get_contents($dir . '/state.json'), true);
        if (!is_array($state) || empty($state['status'])) {
            return $res;
        }
        $res['status'] = in_array($state['status'], array('running', 'ok', 'error'), true) ? $state['status'] : '';
        $res['error'] = isset($state['error']) ? (string)$state['error'] : '';
        $log_file = $dir . '/install.log';
        $lines = is_file($log_file) ? (array)@file($log_file, FILE_IGNORE_NEW_LINES) : array();
        $res['log'] = implode("\n", array_slice($lines, -60));
        $ts = !empty($state['finished']) ? (int)$state['finished'] : (isset($state['started']) ? (int)$state['started'] : 0);
        $res['time'] = $ts ? date('d.m.Y H:i', $ts) : '';
        if ($res['status'] === 'running') {
            $last = max(is_file($log_file) ? (int)filemtime($log_file) : 0, isset($state['started']) ? (int)$state['started'] : 0);
            if (time() - $last > 360) {
                $res['status'] = 'error';
                $res['error'] = 'прервано: журнал не обновлялся больше 6 минут';
                $res['log'] .= ($res['log'] !== '' ? "\n" : '') . 'Прервано.';
            }
        }
        return $res;
    }

    /**
     * Команда PHP для фонового скачивания:
     * 1. PATH_TO_PHP из config.php MajorDoMo — если это существующий исполняемый файл;
     * 2. иначе PHP_BINARY — интерпретатор, который выполняет этот запрос (на KSWEB
     *    PATH_TO_PHP может указывать на недоступный путь, а настоящий php-cgi — в другом
     *    месте; на Android 10+ исполняемые файлы бывают только в папке библиотек приложения).
     *    Только если в имени есть «php» и нет «fpm»: под php-fpm или модулем Apache
     *    (httpd) там не интерпретатор, который можно запустить со скриптом.
     *    С ним передаётся тот же php.ini (-c), чтобы были те же расширения (curl);
     * 3. иначе PATH_TO_PHP как есть (имя команды, например «php») или «php».
     * Для php-cgi добавляются -q (без заголовков), register_argc_argv (аргументы) и
     * max_execution_time=0 (у CGI по умолчанию 30 с).
     */
    function phpCommand()
    {
        $cfg = defined('PATH_TO_PHP') && PATH_TO_PHP != '' ? trim((string)PATH_TO_PHP) : '';
        $bin = '';
        $ini = '';
        if ($cfg !== '' && strpbrk($cfg, '/\\') !== false && @is_file($cfg) && @is_executable($cfg)) {
            $bin = $cfg;
        } elseif (defined('PHP_BINARY') && PHP_BINARY !== '' && @is_file(PHP_BINARY) && @is_executable(PHP_BINARY)
            && stripos(basename(PHP_BINARY), 'php') !== false && stripos(basename(PHP_BINARY), 'fpm') === false
        ) {
            $bin = PHP_BINARY;
            $loaded = function_exists('php_ini_loaded_file') ? php_ini_loaded_file() : false;
            $ini = is_string($loaded) && $loaded !== '' ? $loaded : '';
        }
        if ($bin === '') {
            return $cfg !== '' ? $cfg : 'php'; // как настроено (имя команды или своя строка)
        }
        $cmd = escapeshellarg($bin);
        if ($ini !== '') {
            $cmd .= ' -c ' . escapeshellarg($ini);
        }
        $is_cgi = $bin === PHP_BINARY ? strpos(PHP_SAPI, 'cgi') === 0 : stripos(basename($bin), 'cgi') !== false;
        if ($is_cgi) {
            $cmd .= ' -q -d register_argc_argv=1 -d max_execution_time=0';
        }
        return $cmd;
    }

    /**
     * Кнопка «Скачать»: скачивает дополнительные библиотеки из npm в cms/tinyfm/assets-extra/.
     * Запускается фоновым процессом PHP (PATH_TO_PHP), чтобы страница не ждала минутами,
     * а журнал был виден сразу. Если фоновый запуск не сработал за 10 секунд (нет exec/popen,
     * неверный PATH_TO_PHP) — скачивает в этом же запросе, журнал будет виден после.
     *
     * Сессия MajorDoMo (prj) закрывается до запуска: PHP держит файл сессии заблокированным
     * весь запрос, и пока он идёт, ВСЕ остальные страницы панели этого браузера ждут.
     */
    function installAssets()
    {
        global $session;
        require_once DIR_MODULES . $this->name . '/assets_install.php';
        $dir = tinyfm_assets_status_dir(ROOT . 'cms/cached');
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        if ($this->assetsStatus()['status'] === 'running') {
            return; // уже идёт
        }
        $job_file = $dir . '/job.json';
        // Только абсолютные пути: DIR_MODULES/ROOT в config.php бывают относительными
        // («./modules/» на KSWEB), а php-cgi переходит в папку скрипта (modules/tinyfm/)
        $module_dir = realpath(DIR_MODULES . $this->name);
        if ($module_dir === false) {
            $module_dir = __DIR__;
        }
        // куда ставить: cms/tinyfm/ (внутри будет assets-extra/)
        $dest = dirname($this->extraDir());
        if (!is_dir($dest)) {
            @mkdir($dest, 0777, true);
        }
        $dest_dir = realpath($dest);
        if ($dest_dir === false) {
            $dest_dir = $dest;
        }
        $tmp_dir = realpath(ROOT . 'cms/cached');
        if ($tmp_dir === false) {
            $tmp_dir = ROOT . 'cms/cached';
        }
        $job = array(
            'module_dir' => $dest_dir, // папка, в которой будет assets-extra/
            'tmp_dir' => $tmp_dir,
            'tz' => date_default_timezone_get(), // время в журнале — как в MajorDoMo
            'ca' => tinyfm_assets_ca_detect(), // сертификаты HTTPS — как в веб-запросе
            'registry' => defined('TINYFM_NPM_REGISTRY') ? (string)TINYFM_NPM_REGISTRY : '',
            'proxy' => (defined('USE_PROXY') && USE_PROXY != '') ? (string)USE_PROXY : '',
            'proxy_auth' => (defined('USE_PROXY_AUTH') && USE_PROXY_AUTH != '') ? (string)USE_PROXY_AUTH : '',
            'started' => time(),
        );
        @file_put_contents($dir . '/install.log', date('H:i:s') . " Запуск скачивания…\n");
        tinyfm_assets_state_write($dir, array('status' => 'running', 'started' => time()));
        if (@file_put_contents($job_file, json_encode($job)) === false) {
            tinyfm_assets_state_write($dir, array('status' => 'error', 'started' => time(), 'finished' => time(),
                'error' => 'нет прав на запись в ' . $dir));
            return;
        }
        @chmod($job_file, 0600);

        // Дальше в этом запросе сессия не меняется: сохраняем и снимаем блокировку
        if (is_object($session) && method_exists($session, 'save')) {
            $session->save();
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $php = $this->phpCommand();
        @file_put_contents($dir . '/install.log', date('H:i:s') . ' PHP: ' . $php . "\n", FILE_APPEND);
        if (tinyfm_assets_spawn($php . ' ' . escapeshellarg($module_dir . '/assets_install.php')
            . ' --job ' . escapeshellarg($job_file))
        ) {
            for ($i = 0; $i < 100; $i++) {
                clearstatcache(); // иначе is_file() отдаёт закэшированный результат
                if (!is_file($job_file)) {
                    break;
                }
                usleep(100000); // фоновый процесс забирает задание
            }
        }
        clearstatcache();
        if (is_file($job_file)) {
            @file_put_contents($dir . '/install.log', date('H:i:s')
                . " Фоновый запуск не удался — скачивание в этом запросе (страница откроется по окончании)\n", FILE_APPEND);
            tinyfm_assets_run_job($job_file);
        }
    }

    function install($data = '')
    {
        parent::install();
    }

    function uninstall()
    {
        global $session;
        if (isset($session->data['TINYFM'])) {
            unset($session->data['TINYFM']);
        }
        parent::uninstall();
    }
}
