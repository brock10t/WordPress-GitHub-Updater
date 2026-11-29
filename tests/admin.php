<?php
/** Administration boundary and escaped-rendering checks with WordPress doubles. */
use TenT\GitHubUpdater\Admin\Registry_Page;
use TenT\GitHubUpdater\Registry\Registry;

require __DIR__ . '/support/admin-environment.php';
foreach (array(false, true) as $multisite) {
    $options = array(); $networks = array(); $network = 1; $writes = 0; $fail_write = false;
    $admin_context = true; $network_context = $multisite;
    $permissions = array('update_plugins' => true, 'manage_network_plugins' => true);
    $plugins = array(
        'fixture/main.php' => array('Name' => '<script>fixture</script>', 'Version' => '<unsafe>', 'UpdateURI' => ''),
        'other/main.php' => array('Name' => 'Other', 'UpdateURI' => 'https://github.com/owner/other'),
        'legacy.php' => array('Name' => 'Standalone', 'UpdateURI' => ''),
    );
    $hooks = array(); $menus = array(); $notices = array();
    $page = new Registry_Page();
    $notice_key = (new ReflectionMethod($page, 'notice_key'))->invoke($page);
    $admin_session='other-session';
    check_registry($notice_key !== (new ReflectionMethod($page, 'notice_key'))->invoke($page), 'Notice key isolates sessions');
    unset($admin_session);
    if ($multisite) { $network=2; check_registry($notice_key !== (new ReflectionMethod($page, 'notice_key'))->invoke($page), 'Notice key isolates networks'); $network=1; }
    $page->register_hooks();
    check_registry(isset($hooks[$multisite ? 'network_admin_menu' : 'admin_menu']), 'Menu hook in correct context');
    check_registry(isset($hooks[($multisite ? 'network_admin_edit_' : 'admin_post_') . '10t_gu_check']), 'Authenticated manual-check route');
    check_registry(isset($hooks[($multisite ? 'network_admin_edit_' : 'admin_post_') . '10t_gu_register']), 'Correct authenticated mutation route');
    check_registry(!isset($hooks['admin_post_nopriv_10t_gu_register']), 'No anonymous write route');
    $page->add_menu();
    check_registry(count($menus) === 1, 'Authorized management menu');
    $scope_suffix = $multisite ? ':network:1' : ':site:1';
    $post = array('plugin_basename' => 'fixture/main.php', 'repository_url' => 'https://github.com/owner/fixture', '_wpnonce' => 'nonce:10t_gu_register' . $scope_suffix);
    expect_registry_error($page->process_request('register', $post, 'GET'), 'github_updater_invalid_request_method');
    $bad = $post; unset($bad['_wpnonce']);
    expect_registry_error($page->process_request('register', $bad, 'POST'), 'github_updater_invalid_nonce');
    foreach (array('expired', array('nonce')) as $nonce) {
        $bad = $post; $bad['_wpnonce'] = $nonce;
        expect_registry_error($page->process_request('register', $bad, 'POST'), 'github_updater_invalid_nonce');
    }
    foreach (array('plugin_basename', 'repository_url', 'allow_pending') as $field) {
        $bad = $post; $bad[$field] = array('unexpected');
        expect_registry_error($page->process_request('register', $bad, 'POST'), 'github_updater_invalid_admin_input');
    }
    expect_registry_error($page->process_request('register', $post, 'POST'), 'github_updater_missing_update_uri');
    check_registry(0 === $writes, 'Invalid input and unchecked pending registration do not write');
    $permissions['update_plugins'] = false;
    expect_registry_error($page->process_request('register', $post, 'POST'), 'github_updater_admin_forbidden');
    $page->add_menu(); check_registry(count($menus) === 1, 'No menu for unauthorized user');
    $permissions['update_plugins'] = true;
    $network_context = !$multisite;
    expect_registry_error($page->process_request('register', $post, 'POST'), 'github_updater_admin_forbidden');
    try { $page->render(); throw new LogicException('Unauthorized render allowed'); } catch (RuntimeException $error) { check_registry('denied:403' === $error->getMessage(), 'Wrong-context rendering denied'); }
    $network_context = $multisite;
    if ($multisite) {
        $permissions['manage_network_plugins'] = false;
        expect_registry_error($page->process_request('register', $post, 'POST'), 'github_updater_admin_forbidden');
        $permissions['manage_network_plugins'] = true;
    }
    $check = array('plugin_basename'=>'fixture/main.php','_wpnonce'=>'nonce:10t_gu_check_other/main.php' . $scope_suffix);
    expect_registry_error($page->process_request('check', $check, 'POST'), 'github_updater_invalid_nonce');
    expect_registry_error($page->process_request('check', $check, 'GET'), 'github_updater_invalid_request_method');
    $bad_check=$check; $bad_check['plugin_basename']=array(); expect_registry_error($page->process_request('check', $bad_check, 'POST'), 'github_updater_invalid_admin_input');
    $post['allow_pending'] = '1';
    check_registry($page->process_request('register', $post, 'POST') instanceof TenT\GitHubUpdater\Registry\Registration, 'Explicit pending opt-in succeeds');
    $notices[$notice_key] = array('message' => '<script>notice</script>', 'type' => 'success" onclick="bad');
    ob_start(); $page->render(); $html = ob_get_clean();
    require_once __DIR__ . '/support/admin-markup.php';
    check_admin_markup($html);
    check_registry(str_contains($html, '<th scope="row">') && str_contains($html, 'aria-label="Check now for fixture/main.php"') && str_contains($html, 'aria-label="Remove registration for fixture/main.php"'), 'Table row headers and contextual action names');
    check_registry(!str_contains($html, '<script>') && str_contains($html, '&lt;script&gt;fixture'), 'Escape plugin header and notice output');
    check_registry(str_contains($html, '<br>Installed</th>'), 'Registered installed status visible');
    check_registry(str_contains($html, '&lt;unsafe&gt;') && str_contains($html, 'Update URI: https://github.com/owner/fixture'), 'Escaped version and pending correction visible');
    check_registry(str_contains($html, 'nonce:10t_gu_check_fixture/main.php' . $scope_suffix) && str_contains($html, 'Check now') && str_contains($html, $multisite ? 'network/edit.php?action=10t_gu_check' : 'value="10t_gu_check"'), 'Check form uses basename nonce and correct endpoint');
    check_registry(str_contains($html, 'legacy.php') && str_contains($html, ' disabled'), 'Standalone entries visible but disabled');
    check_registry(1 === preg_match('/<input[^>]+name="allow_pending"[^>]*>/', $html, $pending_input) && !preg_match('/\schecked(?:[\s=>])/', $pending_input[0]), 'Pending checkbox defaults unchecked');
    check_registry(str_contains($html, $multisite ? 'network/edit.php?action=10t_gu_register' : 'admin-post.php'), 'Form uses correct native endpoint');
    check_registry(!isset($notices[$notice_key]), 'Notice consumed once');
    // Current local headers plus cache-only release information; never trust native update transients.
    $plugins['fixture/main.php']['Version'] = '1.0';
    $plugins['fixture/main.php']['UpdateURI'] = 'https://github.com/owner/fixture';
    $scope = $multisite ? 'network:' . $network : 'site:1';
    $cache_key = '10t_gu_releases_v2_' . hash('sha256', $scope . ':2022-11-28:5:100:https://github.com/owner/fixture');
    $release = array('id'=>1,'tag_name'=>'v2.0','draft'=>false,'prerelease'=>false,'published_at'=>'2026-11-28T12:00:00Z','assets'=>array(array('id'=>10,'name'=>'fixture.zip','state'=>'uploaded','size'=>100,'url'=>'https://api.github.com/repos/owner/fixture/releases/assets/10','browser_download_url'=>'https://github.com/owner/fixture/releases/download/v2.0/fixture.zip')));
    $before_writes = $writes;
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'No current cached check') && !str_contains($html, 'No newer stable release'), 'Cold state never claims no update');
    $success_cache = array('schema_version'=>2,'repository_url'=>'https://github.com/owner/fixture','created_at'=>time(),'expires_at'=>time()+43200,'kind'=>'success','releases'=>array($release));
    $notices[$cache_key] = $success_cache;
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'Newer release in cached metadata:') && str_contains($html, '2.0</strong>') && !str_contains($html, 'releases/assets/10') && !str_contains($html, '/download/v2.0/'), 'Cached newer version shown without package URLs/install controls');
    $plugins['fixture/main.php']['Version'] = '2.0.0';
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'No newer stable release'), 'Fresh installed headers recompute cached comparison');
    $notices[$cache_key]['releases'] = array();
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'No stable releases') && !str_contains($html, 'No newer stable release'), 'Completed empty result distinct from no-update');
    $notices[$cache_key] = $success_cache; $notices[$cache_key]['releases'][0]['published_at'] = 'bad';
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'No current cached check'), 'Corrupt cache not shown as healthy');
    unset($notices[$cache_key]);
    $notices[$cache_key . '_cooldown'] = array('created_at'=>time(),'until'=>time()+120,'error'=>array('code'=>'github_updater_api_rate_limited','message'=>'REMOTE_SECRET <script>','data'=>array('retry_at'=>time()+120)));
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'GitHub cooldown') && str_contains($html, 'Retry no earlier than:') && !str_contains($html, 'REMOTE_SECRET') && !str_contains($html, '<script>'), 'Cooldown-only safe fixed guidance and bounded retry shown');
    unset($notices[$cache_key . '_cooldown']);
    $notices[$cache_key] = array('schema_version'=>2,'repository_url'=>'https://github.com/owner/fixture','created_at'=>time(),'expires_at'=>time()+300,'kind'=>'error','error'=>array('code'=>'github_updater_api_timeout','message'=>'REMOTE_SECRET timeout','data'=>array()));
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'GitHub request timed out') && !str_contains($html, 'REMOTE_SECRET') && !str_contains($html, 'No newer stable release'), 'Ordinary cached failure is safe and never healthy');
    $plugins['fixture/main.php']['Version'] = 'unknown';
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(str_contains($html, 'Unsupported installed version') && !str_contains($html, 'GitHub request timed out'), 'Current local version failure takes precedence over cached remote result');
    check_registry($writes === $before_writes, 'Status rendering never writes registrations');
    unset($notices[$cache_key], $notices[$cache_key . '_cooldown']);
    $remove = array('plugin_basename' => 'fixture/main.php', '_wpnonce' => 'nonce:10t_gu_remove_other/main.php' . $scope_suffix);
    expect_registry_error($page->process_request('remove', $remove, 'POST'), 'github_updater_invalid_nonce');
    $remove['_wpnonce'] = 'nonce:10t_gu_remove_fixture/main.php' . $scope_suffix;
    $before = $plugins;
    check_registry(true === $page->process_request('remove', $remove, 'POST'), 'Nonce-bound removal succeeds');
    check_registry($before === $plugins && array() === (new Registry())->all(), 'Only registry record removed');
    // Complete management workflow: orphan removal remains possible, obvious conflicts are explained.
    $orphan = new TenT\GitHubUpdater\Registry\Registration('orphan/main.php', 'owner', 'orphan');
    (new TenT\GitHubUpdater\Registry\Option_Storage())->save(array($orphan->plugin_basename => $orphan));
    $plugins += array(
        'shared/one.php' => array('Name' => 'Shared one'),
        'shared/two.php' => array('Name' => 'Shared two'),
        'Alias/one.php' => array('Name' => 'Alias one'),
        'alias/two.php' => array('Name' => 'Alias two'),
        'ORPHAN/different.php' => array('Name' => '<b>Conflict</b>'),
        'wordpress-github-updater/wordpress-github-updater.php' => array('Name' => 'Updater'),
    );
    $permissions['install_plugins'] = true; $permissions['activate_plugins'] = true;
    $before_writes = $writes; $before_plugins = $plugins;
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry($before_writes === $writes && $before_plugins === $plugins, 'Management rendering writes no registry or installed state');
    check_registry(str_contains($html, 'Not installed — registration retained') && str_contains($html, 'nonce:10t_gu_remove_orphan/main.php' . $scope_suffix), 'Orphan explicitly identified and exact removal remains available');
    check_registry(str_contains($html, '<br>Installed</th>') === false, 'Only registered orphan appears in this table');
    check_registry(str_contains($html, 'plugins.php?page=wordpress-github-updater-install') && str_contains($html, 'Manage installed plugins'), 'Existing native/install workflow links present with capabilities');
    check_registry(str_contains($html, $multisite ? 'network/plugins.php' : 'wp-admin/plugins.php'), 'Navigation uses proper administration context');
    check_registry(str_contains($html, 'remove the registration and register the installed plugin again'), 'Repository change workflow explained');
    check_registry(!str_contains($html, 'will be added later') && !str_contains($html, 'not available yet'), 'Stale unavailable-release copy removed');
    check_registry(preg_match('/<select[^>]+id="10t-gu-plugin"[^>]*>(.*?)<\/select>/s', $html, $select) === 1, 'Installed choices rendered');
    check_registry(!str_contains($select[1], 'wordpress-github-updater/wordpress-github-updater.php'), 'Updater directory excluded from manual registration');
    foreach (array('shared/one.php', 'shared/two.php', 'Alias/one.php', 'alias/two.php', 'ORPHAN/different.php', 'legacy.php') as $unavailable) {
        check_registry(str_contains($select[1], 'value="' . $unavailable . '" disabled'), 'Unavailable choice disabled: ' . $unavailable);
    }
    check_registry(str_contains($select[1], 'multiple plugin entry points') && str_contains($select[1], 'another registration manages this directory') && str_contains($select[1], '&lt;b&gt;Conflict&lt;/b&gt;'), 'Fixed reasons and raw names escaped');
    check_registry(str_contains($select[1], 'value="other/main.php">'), 'Ordinary separate plugin stays selectable');
    check_registry(!str_contains($html, '<button id="submit" disabled="disabled">Register plugin'), 'Eligible registration remains enabled');
    $permissions['install_plugins'] = false; $permissions['activate_plugins'] = false;
    $plugins = array('legacy.php' => $plugins['legacy.php']);
    ob_start(); $page->render(); $html = ob_get_clean();
    check_registry(!str_contains($html, 'Install from GitHub') && !str_contains($html, 'Manage installed plugins'), 'Navigation omitted without corresponding capabilities');
    check_registry(str_contains($html, 'No eligible installed plugins') && str_contains($html, '<button id="submit" disabled="disabled">Register plugin'), 'Empty eligible set explains disabled registration');
    check_registry(str_contains($html, 'Remove registration') && str_contains($html, 'nonce:10t_gu_remove_orphan/main.php' . $scope_suffix), 'Empty eligible set never blocks orphan removal');
    echo 'PASS: ' . ($multisite ? 'network' : 'single-site') . " admin routing, authorization, POST/nonces, pending consent and escaped rendering\n";
}
