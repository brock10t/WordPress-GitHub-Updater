#!/usr/bin/env python3
"""Opt-in rootless Docker compatibility matrix; no host mounts, ports or database."""
import argparse
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import re
import secrets
import stat
import subprocess
import tarfile
import time
import urllib.request
import zipfile

ROOT = Path(__file__).resolve().parents[1]
LABEL = 'com.10t.github-updater.runtime-matrix'
CORE_ROOT_FILES = {'index.php','wp-activate.php','wp-blog-header.php','wp-comments-post.php','wp-cron.php','wp-links-opml.php','wp-load.php','wp-login.php','wp-mail.php','wp-settings.php','wp-signup.php','wp-trackback.php','xmlrpc.php','license.txt','readme.html'}
CONFIG = '''<?php
foreach(array('DB_NAME'=>'TEN_T_DB_NAME','DB_USER'=>'TEN_T_DB_USER','DB_PASSWORD'=>'TEN_T_DB_PASSWORD','DB_HOST'=>'TEN_T_DB_HOST')as$name=>$env){define($name,getenv($env));}
define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
$table_prefix='m'.str_replace('.','',getenv('MATRIX_PHP')).'_'.basename(__DIR__).'_';
foreach(array('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT')as$name){define($name,hash('sha256',getenv('MATRIX_SECRET').$name));}
if(!defined('WP_DEBUG')){define('WP_DEBUG',false);}
if(!defined('DISABLE_WP_CRON')){define('DISABLE_WP_CRON',true);}
if(!defined('FS_METHOD')){define('FS_METHOD','direct');}
if(!defined('WP_DEFAULT_THEME')){define('WP_DEFAULT_THEME','matrix-fixture');}
if(!defined('ABSPATH')){define('ABSPATH',__DIR__.'/');}
require ABSPATH.'wp-settings.php';
'''


def command(args, timeout=600, required=True, input_data=None):
    result = subprocess.run(args, capture_output=True, timeout=timeout, input=input_data)
    if required and result.returncode:
        # Never print a command containing disposable database credentials.
        raise RuntimeError('Command failed: ' + result.stderr.decode(errors='replace')[-1800:])
    return result


def fetch_core(version, folder):
    archive_path = folder / ('wordpress-' + version + '.zip')
    checks_path = folder / ('wordpress-' + version + '-checksums.json')
    if not archive_path.exists() or not checks_path.exists():
        with urllib.request.urlopen('https://wordpress.org/wordpress-' + version + '.zip', timeout=45) as response:
            archive_path.write_bytes(response.read())
        with urllib.request.urlopen('https://api.wordpress.org/core/checksums/1.0/?version=' + version + '&locale=en_US', timeout=30) as response:
            checks_path.write_text(json.dumps(json.load(response)['checksums']))
    checks = json.loads(checks_path.read_text())
    with zipfile.ZipFile(archive_path) as archive:
        for name, expected in checks.items():
            if hashlib.md5(archive.read('wordpress/' + name)).hexdigest() != expected:
                raise RuntimeError('Official WordPress file checksum mismatch: ' + version + '/' + name)
    return {'version': version, 'files_verified': len(checks), 'sha256': hashlib.sha256(archive_path.read_bytes()).hexdigest()}


def add_bytes(archive, name, data):
    path = PurePosixPath(name)
    if path.is_absolute() or '..' in path.parts or '\\' in name:
        raise ValueError('Unsafe matrix input path.')
    info = tarfile.TarInfo(name)
    info.size = len(data)
    info.mode = 0o644
    info.mtime = 0
    archive.addfile(info, io.BytesIO(data))


def input_archive(path, cores, current, package, example=None):
    project_files = [ROOT / 'wordpress-github-updater.php']
    project_files += list((ROOT / 'includes').rglob('*.php')) + list((ROOT / 'tests').rglob('*.php'))
    project_files += [ROOT / name for name in ['README.md','USER-GUIDE.md','PUBLISHING.md','ARCHITECTURE.md','DEVELOPMENT.md','DESIGN.md']]
    with tarfile.open(path, 'w:gz') as archive:
        for file in sorted(set(project_files)):
            if file.is_symlink() or not file.is_file():
                raise ValueError('Matrix inputs must be regular files.')
            add_bytes(archive, 'wordpress-github-updater/' + file.relative_to(ROOT).as_posix(), file.read_bytes())
        add_bytes(archive, 'wordpress-github-updater.zip', package.read_bytes())
        if example is not None:
            add_bytes(archive, 'publishing-example.zip', example.read_bytes())
        for version in ['6.6','6.5']:
            with zipfile.ZipFile(cores / ('wordpress-' + version + '.zip')) as source:
                for entry in source.infolist():
                    relative = PurePosixPath(entry.filename).relative_to('wordpress')
                    if entry.is_dir() or str(relative).startswith('wp-content/'):
                        continue
                    if stat.S_ISLNK(entry.external_attr >> 16):
                        raise ValueError('Core archive contains a link.')
                    add_bytes(archive, 'cores/wp' + version.replace('.','') + '/' + str(relative), source.read(entry))
        for base in ['wp-admin','wp-includes']:
            for file in sorted((current / base).rglob('*')):
                if file.is_symlink():
                    raise ValueError('Current public core contains a symlink.')
                if file.is_file() and not any(part.startswith('.') for part in file.relative_to(current).parts):
                    add_bytes(archive, 'cores/current/' + file.relative_to(current).as_posix(), file.read_bytes())
        for name in sorted(CORE_ROOT_FILES):
            file = current / name
            if file.is_file() and not file.is_symlink():
                add_bytes(archive, 'cores/current/' + name, file.read_bytes())
        # No real wp-config, wp-content, database credentials or host plugin copies.
        for key in ['wp66','wp65','current']:
            add_bytes(archive, 'cores/' + key + '/wp-config.php', CONFIG.encode())
            add_bytes(archive, 'cores/' + key + '/wp-content/themes/matrix-fixture/style.css', b'/* Theme Name: Private matrix fixture */')
            add_bytes(archive, 'cores/' + key + '/wp-content/themes/matrix-fixture/index.php', b'<?php // Private fixture theme.')
            for file in sorted([ROOT / 'wordpress-github-updater.php', *(ROOT / 'includes').rglob('*.php')]):
                add_bytes(archive, 'cores/' + key + '/wp-content/plugins/wordpress-github-updater/' + file.relative_to(ROOT).as_posix(), file.read_bytes())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--current-wordpress', required=True, type=Path)
    parser.add_argument('--output', required=True, type=Path)
    parser.add_argument('--context', default='rootless')
    parser.add_argument('--core-cache', default='/tmp/10t-runtime-cores', type=Path)
    parser.add_argument('--php', nargs='+', default=['8.2','8.3','8.4','8.5','8.1'], choices=['8.1','8.2','8.3','8.4','8.5'])
    parser.add_argument('--normal-install-only', action='store_true', help='Audit native ZIP installation/activation/deactivation on supported single-site pairs only.')
    parser.add_argument('--multisite-install-only', action='store_true', help='Audit native ZIP installation and network lifecycle on disposable Multisite.')
    parser.add_argument('--registration-only', action='store_true', help='Audit persistent existing-plugin registration and native Network Admin workflow.')
    parser.add_argument('--github-install-only', action='store_true', help='Audit composed GitHub installation, all native single-site cases and Network Admin review/confirmation.')
    parser.add_argument('--updates-only', action='store_true', help='Audit manual, automatic and mixed-source bulk native updates.')
    parser.add_argument('--failures-only', action='store_true', help='Audit malformed packages, API failures, stale offers and registration conflicts.')
    parser.add_argument('--self-update-only', action='store_true', help='Audit packaged self-update identity, manual failure/recovery and automatic native replacement.')
    parser.add_argument('--security-review-only', action='store_true', help='Verify all standalone checks, native HTTP parser bounds and critical install/update/self-update paths.')
    parser.add_argument('--publishing-only', action='store_true', help='Verify the documented generic package example and the updater documentation ZIP.')
    parser.add_argument('--self-rollback-only', action='store_true', help='Verify native automatic self failure/rollback, fresh baseline and healthy recovery.')
    parser.add_argument('--multisite-updates-only', action='store_true', help='Verify native Multisite manual/automatic/bulk updates and rollback with fresh site checks.')
    parser.add_argument('--multisite-self-updates-only', action='store_true', help='Verify native network-active self replacement, rollback and fresh recovery.')
    parser.add_argument('--http-health-only', action='store_true', help='Verify real loopback active-plugin health, PHP fatal rollback and recovery on private Multisite.')
    parser.add_argument('--single-http-health-only', action='store_true', help='Verify real single-site managed-plugin HTTP healthy/fatal/refused-connection rollback and recovery.')
    parser.add_argument('--frontend-health-only', action='store_true', help='Verify full native front-page/theme HTTP rendering and theme-fatal rollback/recovery.')
    parser.add_argument('--scheduled-updates-only', action='store_true', help='Verify actual recurring wp-cron automatic runs and captured native notification/dedup behavior.')
    parser.add_argument('--multisite-scheduled-only', action='store_true', help='Verify real native Multisite cron main-site policy, network notification recipient and rollback/recovery.')
    parser.add_argument('--mixed-notifications-only', action='store_true', help='Verify native scheduled mixed plugin results, aggregate mail and per-plugin history.')
    parser.add_argument('--multisite-mixed-only', action='store_true', help='Verify native Multisite two-plugin mixed scheduled results, network aggregate mail and recovery.')
    parser.add_argument('--maintenance-cache-only', action='store_true', help='Isolate native maintenance PHP include caching without updater or database bootstrap.')
    parser.add_argument('--mixed-listener-opcache', choices=['off','always-revalidate','default'], default='off', help='Explicit private Multisite mixed HTTP listener cache configuration.')
    args = parser.parse_args()
    if sum([args.normal_install_only, args.multisite_install_only, args.registration_only, args.github_install_only, args.updates_only, args.failures_only, args.self_update_only, args.security_review_only, args.publishing_only, args.self_rollback_only, args.multisite_updates_only, args.multisite_self_updates_only, args.http_health_only, args.single_http_health_only, args.frontend_health_only, args.scheduled_updates_only, args.multisite_scheduled_only, args.mixed_notifications_only, args.multisite_mixed_only, args.maintenance_cache_only]) > 1:
        parser.error('Choose one installation audit mode.')
    if (args.normal_install_only or args.multisite_install_only or args.registration_only or args.github_install_only or args.updates_only or args.failures_only or args.self_update_only or args.security_review_only or args.publishing_only or args.self_rollback_only or args.multisite_updates_only or args.multisite_self_updates_only or args.http_health_only or args.single_http_health_only or args.frontend_health_only or args.scheduled_updates_only or args.multisite_scheduled_only or args.mixed_notifications_only or args.multisite_mixed_only or args.maintenance_cache_only) and '8.1' in args.php:
        parser.error('Installation audit modes require explicitly supported --php branches')
    if args.mixed_listener_opcache != 'off' and not args.multisite_mixed_only:
        parser.error('Listener cache overrides require --multisite-mixed-only.')
    output = args.output.resolve()
    output.mkdir(mode=0o700, parents=True, exist_ok=False)
    args.core_cache.mkdir(parents=True, exist_ok=True)
    current = args.current_wordpress.resolve(strict=True)
    docker = ['docker','--context',args.context]
    command(docker + ['info','--format','{{.ServerVersion}}'], timeout=30)
    run_id = '10t-runtime-' + secrets.token_hex(6)
    network = run_id + '-net'
    db = run_id + '-db'
    owned = []
    report = {'run_id':run_id,'context':args.context,'status':'running','cores':{},'images':{},'results':[],'cleanup_complete':False}
    def save():
        (output / 'report.json').write_text(json.dumps(report, indent=2) + '\n')
    def execute(container, label, argv, marker=None, scenarios=None, scenario_pattern=None):
        result = command(docker + ['exec','--workdir','/workspace/wordpress-github-updater',container,*argv], required=False)
        text = result.stdout.decode(errors='replace')
        errors = result.stderr.decode(errors='replace')
        (output / (label + '.log')).write_text(text + errors)
        ok = result.returncode == 0 and not errors and (marker is None or marker in text)
        entry = {'label':label,'passed':ok,'exit_code':result.returncode}
        if scenarios is not None:
            observed = re.findall(scenario_pattern or r'^PASS: native (?:confirmed install|negative preview) ([a-z-]+),', text, re.M)
            ok = ok and len(observed) == len(scenarios) and set(observed) == set(scenarios)
            entry.update({'passed':ok,'expected_scenarios':scenarios,'completed_scenarios':observed})
        report['results'].append(entry)
        save()
        if not ok:
            raise RuntimeError('Matrix case failed: ' + label + '\n' + (errors or text)[-1800:])
        print('PASS: ' + label, flush=True)
        return text
    try:
        for version in ['6.6','6.5']:
            report['cores'][version] = fetch_core(version, args.core_cache)
        current_source = (current / 'wp-includes/version.php').read_text()
        report['cores']['current'] = {'version':re.search(r"\$wp_version\s*=\s*'([^']+)'",current_source)[1], 'source':'local public core only; no wp-config/wp-content'}
        release_version = re.search(r'^ \* Version: ([^\r\n]+)$',(ROOT / 'wordpress-github-updater.php').read_text(),re.M)
        if release_version is None:
            raise RuntimeError('Cannot identify packaged release version.')
        release_tag = 'v' + release_version[1]
        report['release_version'] = release_version[1]
        report['mixed_listener_opcache'] = args.mixed_listener_opcache
        package = output / 'wordpress-github-updater.zip'
        command(['python3',str(ROOT / 'tools/build-release.py'),'--allow-dirty','--output',str(package)])
        payload = output / 'input.tar.gz'
        example = None
        if args.publishing_only:
            guide = (ROOT / 'PUBLISHING.md').read_text()
            scripts = re.findall(r'```python\n(.*?)```', guide, re.S)
            headers = re.findall(r'```php\n(.*?)```', guide, re.S)
            if len(scripts) != 1 or len(headers) != 1:
                raise RuntimeError('Expected one documented packaging script and main header example.')
            workspace = output / 'example-source'
            stage = workspace / 'build/example-plugin'
            (stage / 'includes').mkdir(parents=True)
            (stage / 'assets').mkdir()
            (stage / 'main.php').write_text(headers[0])
            (stage / 'includes/library.php').write_text('<?php /* Runtime fixture library. */')
            (stage / 'assets/style.css').write_text('.example { display: block; }')
            (stage / 'README.md').write_text('Public example runtime package.')
            result = subprocess.run(['python3','-c',scripts[0]],cwd=workspace,capture_output=True)
            if result.returncode:
                raise RuntimeError('Documented packaging example failed: ' + result.stderr.decode(errors='replace')[-1200:])
            example = workspace / 'dist/example-plugin.zip'
            report['publishing_example'] = {'sha256':hashlib.sha256(example.read_bytes()).hexdigest(),'source':'Exact Python/header blocks from PUBLISHING.md; synthetic fixture, no publication.'}
        input_archive(payload, args.core_cache, current, package, example)
        report['input_sha256'] = hashlib.sha256(payload.read_bytes()).hexdigest()
        save()
        command(docker + ['network','create','--internal','--label',LABEL+'='+run_id,network])
        owned.append(('network',network))
        password = secrets.token_hex(24)
        root_password = secrets.token_hex(24)
        secret = secrets.token_hex(32)
        def image(tag):
            existing = command(docker + ['image','inspect',tag], required=False)
            if existing.returncode:
                command(docker + ['pull',tag])
                existing = command(docker + ['image','inspect',tag])
            info = json.loads(existing.stdout)[0]
            report['images'][tag] = {'id':info['Id'],'digests':info.get('RepoDigests',[])}
            save()
            return info['Id']
        db_image = image('mariadb:10.11')
        command(docker + ['run','--detach','--name',db,'--label',LABEL+'='+run_id,'--network',network,'--network-alias','database','--tmpfs','/var/lib/mysql:rw','--env','MARIADB_DATABASE=wgu','--env','MARIADB_USER=wgu','--env','MARIADB_PASSWORD='+password,'--env','MARIADB_ROOT_PASSWORD='+root_password,db_image])
        owned.append(('container',db))
        for attempt in range(90):
            ready = command(docker + ['exec',db,'sh','-c','exec mariadb-admin --host=127.0.0.1 --protocol=tcp --user=root --password="$MARIADB_ROOT_PASSWORD" ping --silent'], required=False, timeout=10)
            if ready.returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError('Private database did not become ready.')
        for php in args.php:
            container = run_id + '-php' + php.replace('.','')
            runtime_image = image('wordpress:php'+php+'-apache')
            command(docker + ['run','--detach','--name',container,'--label',LABEL+'='+run_id,'--network',network,'--read-only','--cap-drop','ALL','--security-opt','no-new-privileges','--tmpfs','/tmp:rw,mode=1777','--tmpfs','/workspace:rw,mode=0755','--tmpfs','/var/www/html:rw,mode=0755','--env','TEN_T_RUNTIME_MATRIX=1','--env','TEN_T_DB_HOST=database','--env','TEN_T_DB_NAME=wgu','--env','TEN_T_DB_USER=wgu','--env','TEN_T_DB_PASSWORD='+password,'--env','MATRIX_SECRET='+secret,'--env','MATRIX_PHP='+php,'--env','TEN_T_MS_MIXED_CACHE='+args.mixed_listener_opcache,'--entrypoint','sleep',runtime_image,'infinity'])
            owned.append(('container',container))
            command(docker + ['exec','-i',container,'tar','--no-same-owner','-xzf','-','-C','/workspace'], input_data=payload.read_bytes())
            info = execute(container,'php'+php+'-runtime',['php','-r','echo json_encode(array("php"=>PHP_VERSION,"int_size"=>PHP_INT_SIZE,"mysqli"=>extension_loaded("mysqli"),"zlib"=>function_exists("inflate_init"),"ziparchive"=>class_exists("ZipArchive")));'])
            report['images']['wordpress:php'+php+'-apache']['runtime'] = json.loads(info)
            runtime = json.loads(info)
            if not runtime['php'].startswith(php+'.') or runtime['int_size'] != 8 or not runtime['mysqli'] or not runtime['zlib']:
                raise RuntimeError('Unexpected runtime capabilities.')
            if args.maintenance_cache_only:
                for key in ['wp66','current']:
                    execute(container,'php'+php+'-'+key+'-maintenance-cache',['php','tests/integration/native-maintenance-cache.php','/workspace/cores/'+key],'PASS: isolated native maintenance cache comparison complete.')
                continue
            if args.multisite_mixed_only:
                steps = ['prepare']
                for case in ['successfirst','failurefirst','disabled','recovery']:
                    steps.extend(['baseline-'+case,'run-'+case,'verify-'+case])
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    execute(container,prefix+'-multisite-mixed',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--mixed-updates'],'PASS: removed ',scenarios=steps,scenario_pattern=r'^PASS: Multisite mixed ([a-z-]+),')
                continue
            if args.multisite_scheduled_only:
                steps = ['prepare']
                for case in ['healthy','fatal','recovery','disabled','optout','secondary']:
                    if case != 'recovery':
                        steps.append('baseline-'+case)
                    steps.extend(['run-'+case,'verify-'+case])
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    execute(container,prefix+'-multisite-scheduled',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--scheduled-updates'],'PASS: removed ',scenarios=steps,scenario_pattern=r'^PASS: Multisite cron ([a-z-]+),')
                continue
            if args.single_http_health_only or args.frontend_health_only or args.scheduled_updates_only or args.mixed_notifications_only:
                phases = ['install','register','healthy','fresh-healthy','reset-fatal','fatal','fresh-rollback-fatal','recovery-fatal','fresh-recovery-fatal','reset-transport','transport','fresh-rollback-transport','recovery-transport','fresh-recovery-transport','cleanup']
                if args.frontend_health_only:
                    phases[-1:-1] = ['reset-themefatal','themefatal','fresh-rollback-themefatal','recovery-themefatal','fresh-recovery-themefatal']
                if args.scheduled_updates_only:
                    phases = ['install','register','healthy','fresh-healthy','reset-fatal','fatal','fresh-rollback-fatal','repeatfatal','fresh-rollback-repeatfatal','recovery-fatal','fresh-recovery-fatal','reset-package','package','fresh-rollback-package','repeatpackage','fresh-rollback-repeatpackage','recovery-package','fresh-recovery-package','reset-silent','silent','fresh-silent','reset-optout','optout','fresh-rollback-optout','recovery-optout','fresh-recovery-optout','cleanup']
                if args.mixed_notifications_only:
                    phases = ['install','register','mixed-prepare']
                    for case in ['successfirst','failurefirst','disabled','recovery']:
                        phases.extend(['reset-'+case,'run-'+case,'fresh-'+case])
                    phases.append('cleanup')
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    execute(container,prefix+('-mixed-notifications' if args.mixed_notifications_only else '-scheduled-updates' if args.scheduled_updates_only else '-frontend-health' if args.frontend_health_only else '-single-http-health'),['php','tests/integration/native-http-single.php',core]+(['--mixed'] if args.mixed_notifications_only else ['--scheduled'] if args.scheduled_updates_only else ['--frontend'] if args.frontend_health_only else []),'PASS: single HTTP phase cleanup,',scenarios=phases,scenario_pattern=r'^PASS: single HTTP phase ([a-z-]+),')
                continue
            if args.multisite_self_updates_only or args.http_health_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    cases = ['prepare']
                    for case in (['automatic','fatal'] if args.http_health_only else ['manual','automatic','fatal','loopback','postinstall']):
                        cases.extend(['baseline-'+case,'run-'+case])
                        if case in ['fatal','loopback','postinstall']:
                            cases.extend(['freshrollback-'+case,'recovery-'+case])
                        cases.append('fresh-'+case)
                    execute(container,prefix+('-http-health' if args.http_health_only else '-multisite-self-updates'),['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--http-self-updates' if args.http_health_only else '--self-updates'],'PASS: removed ',scenarios=cases,scenario_pattern=r'^PASS: Multisite self ([a-z-]+),')
                continue
            if args.multisite_updates_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    cases = ['manual-site','manual-network','manual-post-failure','auto-inactive','auto-site','auto-network','auto-optout','auto-fatal','auto-loopback','auto-install-failure','bulk-success','bulk-invalid']
                    execute(container,prefix+'-multisite-updates',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--updates'],'PASS: removed ', scenarios=[kind+' '+case for case in cases for kind in ['native update','fresh verification']], scenario_pattern=r'^PASS: Multisite ((?:native update|fresh verification) [a-z-]+),')
                continue
            if args.self_rollback_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    for mode in ['automatic-fatal','automatic-loopback','automatic-install-failure','automatic']:
                        marker = 'PASS: phase fresh-rollback complete' if mode != 'automatic' else 'PASS: automatic eligible self replacement'
                        execute(container,prefix+'-'+mode,['php','tests/integration/native-self-update.php',core,'/workspace/wordpress-github-updater.zip',release_tag,mode],marker)
                continue
            if args.security_review_only:
                for suite in sorted((ROOT / 'tests').glob('*.php')):
                    argv = ['php','-d','error_reporting=32767','tests/'+suite.name]
                    if suite.name == 'unsupported-environment.php':
                        argv.append('wordpress')
                    execute(container,'php'+php+'-'+suite.stem,argv,'PASS:')
                tag = 'v' + re.search(r'^ \* Version: ([^\r\n]+)$',(ROOT / 'wordpress-github-updater.php').read_text(),re.M)[1]
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-http-encoding',['php','tests/integration/native-http-encoding.php',core],'PASS: native Requests negative control reproduces expansion;')
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    for kind in ['manual','automatic','bulk','install']:
                        source = (ROOT / ('tests/integration/native-'+kind+'.php')).read_text()
                        modes = re.search(r'\$modes = array\((.*?)\);',source,re.S)
                        if modes is None:
                            raise RuntimeError('Cannot identify security regression scenarios.')
                        scenarios = re.findall(r"'([^']+)'",modes[1])
                        pattern = r'^PASS: native (?:confirmed install|negative preview) ([a-z-]+),' if kind == 'install' else r'^PASS: native '+kind+r' ([a-z-]+)[:,]'
                        execute(container,prefix+'-'+kind,['php','tests/integration/native-'+kind+'.php',core,'all'],'PASS:',scenarios=scenarios,scenario_pattern=pattern)
                    execute(container,prefix+'-self-failures',['php','tests/integration/native-self-update.php',core,'/workspace/wordpress-github-updater.zip',tag,'failures'],'PASS: phase fresh complete')
                    execute(container,prefix+'-self-automatic',['php','tests/integration/native-self-update.php',core,'/workspace/wordpress-github-updater.zip',tag,'automatic'],'PASS: automatic eligible self replacement')
                continue
            if args.self_update_only:
                version = re.search(r'^ \* Version: ([^\r\n]+)$',(ROOT / 'wordpress-github-updater.php').read_text(),re.M)
                if version is None:
                    raise RuntimeError('Cannot identify current self-update version.')
                tag = 'v' + version[1]
                for suite in ['self-update-metadata','self-update-routing','packaged-plugin','validated-handoff','native-router']:
                    execute(container,'php'+php+'-'+suite,['php','-d','error_reporting=32767','tests/'+suite+'.php'],'PASS:')
                cases = re.findall(r"^  '([^']+)'=>array\(",(ROOT / 'tests/support/self-update-failures.php').read_text(),re.M)
                if not cases or len(set(cases)) != len(cases):
                    raise RuntimeError('Invalid self-release failure scenario list.')
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    execute(container,prefix+'-packaged-bootstrap',['php','tests/integration/native-release-package.php',core,'/workspace/wordpress-github-updater.zip',tag],'PASS: complete release inventory/SHA256')
                    execute(container,prefix+'-self-metadata',['php','tests/integration/native-self-update-metadata.php',core],'PASS: native updater header discovery')
                    execute(container,prefix+'-self-failures',['php','tests/integration/native-self-update.php',core,'/workspace/wordpress-github-updater.zip',tag,'failures'],'PASS: phase fresh complete',scenarios=cases,scenario_pattern=r'^PASS: phase failure:([a-z_]+) complete$')
                    execute(container,prefix+'-self-automatic',['php','tests/integration/native-self-update.php',core,'/workspace/wordpress-github-updater.zip',tag,'automatic'],'PASS: automatic eligible self replacement with opt-out and mocked health verified;')
                continue
            if args.failures_only:
                suites = ['api-client','api-resilience','api-response-matrix','cached-releases','stable-releases','check-state','archive-manifest','zip-inspector','zip-contents','packaged-plugin','staged-files','asset-downloader','replacement-check','registry','option-storage','registry-lock','installed-plugins','update-uri','repository','install-destination','install-package-discovery','install-registry-coordination','validated-handoff','native-router','native-session']
                for suite in suites:
                    execute(container,'php'+php+'-'+suite,['php','-d','error_reporting=32767','tests/'+suite+'.php'],'PASS:')
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/runtime-matrix-worker.php',core,'install'],'PASS: matrix phase install complete')
                    for kind,pattern in [('manual',r'^PASS: native manual ([a-z-]+)[:,]'),('install',r'^PASS: native (?:confirmed install|negative preview) ([a-z-]+),')]:
                        source = (ROOT / ('tests/integration/native-'+kind+'.php')).read_text()
                        modes = re.search(r'\$modes = array\((.*?)\);',source,re.S)
                        if modes is None:
                            raise RuntimeError('Cannot identify native failure scenarios.')
                        scenarios = re.findall(r"'([^']+)'",modes[1])
                        if not scenarios or len(set(scenarios)) != len(scenarios):
                            raise RuntimeError('Invalid native failure scenarios.')
                        execute(container,prefix+'-failure-'+kind,['php','tests/integration/native-'+kind+'.php',core,'all'],'PASS:',scenarios=scenarios,scenario_pattern=pattern)
                    for phase in ['prepare','read-remove','final']:
                        execute(container,prefix+'-registration-'+phase,['php','tests/integration/native-registration.php',core,phase],'PASS: registration phase '+phase)
                continue
            if args.updates_only:
                for suite in ['manual-check','update-metadata','upgrade-guard','native-session','native-router','validated-handoff']:
                    execute(container,'php'+php+'-'+suite,['php','-d','error_reporting=32767','tests/'+suite+'.php'],'PASS:')
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/runtime-matrix-worker.php',core,'install'],'PASS: matrix phase install complete')
                    for kind in ['manual','automatic','bulk']:
                        source = (ROOT / ('tests/integration/native-'+kind+'.php')).read_text()
                        modes = re.search(r'\$modes = array\((.*?)\);',source,re.S)
                        if modes is None:
                            raise RuntimeError('Cannot identify native update scenarios.')
                        scenarios = re.findall(r"'([^']+)'", modes[1])
                        if not scenarios or len(set(scenarios)) != len(scenarios):
                            raise RuntimeError('Invalid native update scenarios.')
                        execute(container,prefix+'-'+kind,['php','tests/integration/native-'+kind+'.php',core,'all'],'PASS:',scenarios=scenarios,scenario_pattern=r'^PASS: native '+kind+r' ([a-z-]+)[:,]')
                continue
            if args.github_install_only:
                suites = ['install-destination','install-package-discovery','install-page','install-registry-coordination','install-release-discovery','install-review-record','install-review-service','install-review-storage']
                for suite in suites:
                    execute(container,'php'+php+'-'+suite,['php','-d','error_reporting=32767','tests/'+suite+'.php'],'PASS:')
                install_source = (ROOT / 'tests/integration/native-install.php').read_text()
                modes = re.search(r'\$modes = array\((.*?)\);', install_source, re.S)
                if modes is None:
                    raise RuntimeError('Cannot identify expected native install scenarios.')
                scenarios = re.findall(r"'([^']+)'", modes[1])
                if not scenarios or len(scenarios) != len(set(scenarios)):
                    raise RuntimeError('Invalid native install scenario list.')
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/runtime-matrix-worker.php',core,'install'],'PASS: matrix phase install complete')
                    execute(container,prefix+'-github-install',['php','tests/integration/native-install.php',core,'all'],'PASS:',scenarios=scenarios)
                    execute(container,prefix+'-network-github-install',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--management'],'PASS: fresh-request native network installation/strict registration, consumed network review, separate Network activate link and no activation/temp leak.')
                continue
            if args.registration_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-setup',['php','tests/integration/runtime-matrix-worker.php',core,'install'],'PASS: matrix phase install complete')
                    for phase in ['prepare','read-remove','final']:
                        execute(container,prefix+'-registration-'+phase,['php','tests/integration/native-registration.php',core,phase],'PASS: registration phase '+phase)
                    execute(container,prefix+'-network-registration',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--management'],'PASS: removed ')
                continue
            if args.multisite_install_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    execute(container,prefix+'-normal-setup',['php','tests/integration/native-normal-install.php',core,'setup'],'PASS: normal installation phase setup')
                    execute(container,prefix+'-multisite-install',['php','tests/integration/native-multisite-activation.php',core,'--create-disposable-network','--zip-install'],'PASS: removed ')
                continue
            if args.normal_install_only or args.publishing_only:
                for key in ['wp66','current']:
                    core = '/workspace/cores/' + key
                    prefix = 'php' + php + '-' + key
                    for phase in ['setup','install','fresh','inactive']:
                        if phase == 'install':
                            tag = 'v' + re.search(r'^ \* Version: ([^\r\n]+)$',(ROOT / 'wordpress-github-updater.php').read_text(),re.M)[1]
                            execute(container,prefix+'-packaged-bootstrap',['php','tests/integration/native-release-package.php',core,'/workspace/wordpress-github-updater.zip',tag],'PASS: complete release inventory/SHA256')
                        execute(container,prefix+'-normal-'+phase,['php','tests/integration/native-normal-install.php',core,phase],'PASS: normal installation phase '+phase)
                    if args.publishing_only:
                        execute(container,prefix+'-publishing-example',['php','tests/integration/native-publishing-example.php',core],'PASS: documented publishing example')
                continue
            if php != '8.1':
                php_test = '$files=glob("tests/*.php");sort($files);foreach($files as$file){$args=escapeshellarg(PHP_BINARY)." -d error_reporting=32767 ".escapeshellarg($file).(basename($file)==="unsupported-environment.php"?" wordpress":"");passthru($args,$status);if($status){exit($status);}}echo "PASS: all ".count($files)." standalone runners\\n";'
                execute(container,'php'+php+'-standalone',['php','-r',php_test], 'PASS: all 46 standalone runners')
                cores = ['wp66','current']
            else:
                for mode in ['php','both']:
                    execute(container,'php8.1-unsupported-'+mode,['php','tests/unsupported-environment.php',mode],'PASS: '+mode)
                cores = ['wp66','wp65']
            if php == '8.2':
                cores.append('wp65')
            for key in cores:
                core = '/workspace/cores/'+key
                prefix = 'php'+php+'-'+key
                execute(container,prefix+'-install',['php','tests/integration/runtime-matrix-worker.php',core,'install'],'PASS: matrix phase install complete')
                supported = php != '8.1' and key != 'wp65'
                phase = 'verify' if supported else 'forced-unsupported'
                execute(container,prefix+'-'+phase,['php','tests/integration/runtime-matrix-worker.php',core,phase],'PASS: matrix phase '+phase+' complete')
                if php == '8.2' and key == 'wp66':
                    native = [('registry',['native-registry-management.php',core,'audit']),('lifecycle',['native-standard-behavior.php',core]),('install',['native-install.php',core,'all']),('automatic',['native-automatic.php',core,'all']),('bulk',['native-bulk.php',core,'all']),('self',['native-self-update.php',core,'/workspace/wordpress-github-updater.zip',release_tag,'failures']),('multisite',['native-multisite-activation.php',core,'--create-disposable-network','--lifecycle'])]
                    for name,argv in native:
                        execute(container,prefix+'-native-'+name,['php','tests/integration/'+argv[0],*argv[1:]],'PASS:')
        report['status'] = 'passed'
    except Exception as error:
        report['status'] = 'failed'
        report['error'] = str(error)
        print(str(error), flush=True)
    finally:
        clean = True
        for kind,name in reversed(owned):
            inspect = command(docker + ([ 'inspect',name ] if kind=='container' else ['network','inspect',name]), required=False, timeout=30)
            if inspect.returncode:
                clean = False
                continue
            value = json.loads(inspect.stdout)[0]
            labels = value.get('Config',{}).get('Labels',{}) if kind=='container' else value.get('Labels',{})
            if labels.get(LABEL) != run_id:
                clean = False
                continue
            removed = command(docker + (['rm','--force','--volumes',name] if kind=='container' else ['network','rm',name]), required=False, timeout=60)
            clean = clean and removed.returncode == 0
        report['cleanup_complete'] = clean
        save()
        print('Cleanup complete: '+str(clean),flush=True)
    return 0 if report['status']=='passed' and report['cleanup_complete'] else 1


if __name__=='__main__':
    raise SystemExit(main())
