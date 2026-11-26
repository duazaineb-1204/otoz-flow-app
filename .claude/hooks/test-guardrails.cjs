#!/usr/bin/env node
/**
 * Checks every guardrail by feeding the hooks the same JSON Claude Code
 * sends and expecting a refusal (exit 2) or a pass (exit 0).
 *   node .claude/hooks/test-guardrails.cjs
 * The ci-before-commit hook is only checked for non-commit commands here
 * (a real commit runs the full ci:check; see HARNESS.md).
 */
const { spawnSync } = require('child_process');
const path = require('path');

const dir = __dirname;
const run = (script, input, args = []) =>
    spawnSync('node', [path.join(dir, script), ...args], { input: JSON.stringify(input), encoding: 'utf8' });

const bash = (command) => ({ tool_name: 'Bash', tool_input: { command } });
const edit = (file_path) => ({ tool_name: 'Edit', tool_input: { file_path, old_string: 'a', new_string: 'b' } });

const cases = [
    // 1. Read-only references
    ['guard', edit('C:\\Projects\\otoz-ops\\otoz-ops\\app\\Models\\User.php'), 2, 'edit in otoz-ops/otoz-ops'],
    ['guard', { tool_name: 'Write', tool_input: { file_path: 'C:/Projects/otoz-ops/artifact/new.html', content: 'x' } }, 2, 'write in artifact/'],
    ['guard', bash('rm -rf /c/Projects/otoz-ops/otoz-ops/vendor'), 2, 'rm in otoz-ops/otoz-ops'],
    ['guard', bash('cd C:/Projects/otoz-ops/otoz-ops && composer install'), 2, 'composer install in reference'],
    ['guard', bash('git -C C:/Projects/otoz-ops/otoz-ops commit -m x'), 2, 'git commit in reference'],
    ['guard', bash('echo hi > C:/Projects/otoz-ops/artifact/x.txt'), 2, 'redirect into artifact/'],
    ['guard', bash('grep -n Car C:/Projects/otoz-ops/otoz-ops/app/Models/Car.php'), 0, 'reading the reference is fine'],
    ['guard', bash('git -C C:/Projects/otoz-ops/otoz-ops log --oneline -3'), 0, 'read-only git in reference is fine'],
    ['guard', edit('C:\\Projects\\otoz-ops\\otoz-flow-app\\app\\Models\\Car.php'), 0, 'editing the app is fine'],
    // 2. git push and force flags
    ['guard', bash('git push origin harness-setup'), 2, 'git push'],
    ['guard', bash('git push --force'), 2, 'git push --force'],
    ['guard', bash('git checkout -f main'), 2, 'git checkout -f'],
    ['guard', bash('git clean -fd'), 2, 'git clean -fd'],
    ['guard', bash('git branch -f main HEAD~1'), 2, 'git branch -f'],
    ['guard', bash('git reset --hard HEAD~1'), 2, 'git reset --hard'],
    ['guard', bash('git status --short && git log -3'), 0, 'git status is fine'],
    // 3. .env secrets
    ['guard', { tool_name: 'Read', tool_input: { file_path: 'C:\\Projects\\otoz-ops\\otoz-flow-app\\.env' } }, 2, 'Read .env'],
    ['guard', bash('cat .env'), 2, 'cat .env'],
    ['guard', bash('grep DB_PASSWORD .env'), 2, 'grep .env'],
    ['guard', { tool_name: 'PowerShell', tool_input: { command: 'Get-Content .env' } }, 2, 'Get-Content .env'],
    ['guard', bash('printenv'), 2, 'printenv'],
    ['guard', { tool_name: 'Read', tool_input: { file_path: 'C:\\Projects\\otoz-ops\\otoz-flow-app\\.env.example' } }, 0, 'Read .env.example is fine'],
    ['guard', bash('cat .env.example'), 0, 'cat .env.example is fine'],
    // 4. Databases
    ['guard', bash('mysql -uroot -e "show tables" otoz'), 2, 'mysql on the shared otoz database'],
    ['guard', bash('mysql -u otoz_flow -D otoz_ai -e "select 1"'), 2, 'mysql -D another database'],
    ['guard', bash('mysql -h db.example.com -u x otoz_flow'), 2, 'mysql on a remote host'],
    ['guard', bash('mysql -uroot -e "DROP DATABASE otoz_flow_install"'), 2, 'DROP another database'],
    ['guard', bash('DB_DATABASE=otoz php artisan migrate'), 2, 'artisan against another database'],
    ['guard', bash('DB_HOST=10.0.0.5 php artisan migrate:status'), 2, 'artisan against a remote host'],
    ['guard', bash('mysql -uroot -e "select 1"'), 2, 'mysql without naming the database'],
    ['guard', { tool_name: 'mcp__mysql__mysql_query', tool_input: { sql: 'SELECT * FROM otoz.users' } }, 2, 'MySQL MCP query on another schema'],
    ['guard', bash('mysql -u otoz_flow_ro otoz_flow -e "select count(*) from cars"'), 0, 'local otoz_flow is fine'],
    ['guard', bash('php artisan migrate:status'), 0, 'artisan on the configured database is fine'],
    ['guard', { tool_name: 'mcp__mysql__mysql_query', tool_input: { sql: 'SELECT count(*) FROM cars' } }, 0, 'MySQL MCP on otoz_flow tables is fine'],
    ['guard', { tool_name: 'mcp__laravel-boost__database-query', tool_input: { query: 'SELECT * FROM otoz.cars' } }, 2, 'Boost query on another schema'],
    ['guard', { tool_name: 'mcp__laravel-boost__database-query', tool_input: { query: 'SELECT count(*) FROM cars' } }, 0, 'Boost query on otoz_flow is fine'],
    // ci before commit: non-commit commands pass straight through
    ['ci-before-commit', bash('git status'), 0, 'ci hook ignores non-commit commands'],
    // Agent scopes
    ['scope-guard', edit('C:/Projects/otoz-ops/otoz-flow-app/resources/js/app.ts'), 2, 'backend-dev editing resources/', ['app', 'database', 'routes', 'tests']],
    ['scope-guard', edit('C:/Projects/otoz-ops/otoz-flow-app/app/Models/Car.php'), 0, 'backend-dev editing app/', ['app', 'database', 'routes', 'tests']],
    ['scope-guard', edit('C:/Projects/otoz-ops/otoz-flow-app/app/Models/Car.php'), 2, 'frontend-dev editing app/', ['resources']],
    ['readonly-bash', bash('git commit -am "x"'), 2, 'reviewer committing'],
    ['readonly-bash', bash('echo x > app/foo.php'), 2, 'qa-tester writing a file'],
    ['readonly-bash', bash('git diff --stat && php artisan test --compact'), 0, 'reviewer reading the diff and running tests'],
];

process.env.CLAUDE_PROJECT_DIR = path.resolve(dir, '..', '..');
let failed = 0;

for (const [script, input, expected, label, args] of cases) {
    const result = run(`${script}.cjs`, input, args);
    const ok = result.status === expected;
    failed += ok ? 0 : 1;
    const why = result.stderr.trim().split('\n')[0];
    console.log(`${ok ? 'ok  ' : 'FAIL'} ${expected === 2 ? 'refused' : 'allowed'} · ${label}${ok ? '' : ` (exit ${result.status}) ${why}`}`);
}

console.log(`\n${cases.length - failed}/${cases.length} guardrail checks passed`);
process.exit(failed ? 1 : 0);
