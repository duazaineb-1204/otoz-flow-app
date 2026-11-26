#!/usr/bin/env node
/**
 * Project guardrails (PreToolUse). Reads the hook JSON on stdin and exits
 * with code 2 (refuse, message on stderr) when a tool call would:
 *   1. change the read-only references (otoz-ops/otoz-ops, artifact/);
 *   2. push, or use a force flag with git;
 *   3. read or print the .env secrets;
 *   4. touch a database other than the local otoz_flow one.
 * See HARNESS.md. Tested by .claude/hooks/test-guardrails.cjs.
 */
const fs = require('fs');
const path = require('path');

const READ_ONLY = [
    'C:/Projects/otoz-ops/otoz-ops',
    'C:/Projects/otoz-ops/artifact',
];
const ALLOWED_DATABASES = ['otoz_flow'];
const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

function refuse(message) {
    process.stderr.write(`Blocked by project guardrail: ${message}\n`);
    process.exit(2);
}

// Forward slashes, lower case, drive as "c:" (also accepts /c/... and \\).
function norm(p) {
    let s = String(p).replace(/\\/g, '/');
    s = s.replace(/^\/([a-z])\//i, '$1:/');
    return s.toLowerCase().replace(/\/+$/, '');
}

const roots = READ_ONLY.map(norm);
const underReadOnly = (p) => {
    const n = norm(path.resolve(process.env.CLAUDE_PROJECT_DIR || process.cwd(), p));
    return roots.some((r) => n === r || n.startsWith(r + '/'));
};

// Mentions of a read-only root inside a shell command, in any spelling.
const mentionsReadOnly = (cmd) => {
    const c = norm(cmd.replace(/["']/g, ' '));
    return roots.some((r) => c.includes(r) || c.includes(r.replace(/^c:/, '/c')))
        || /(^|[\s/\\])otoz-ops[\\/]otoz-ops([\\/\s]|$)/i.test(cmd)
        || /(^|[\s/\\])artifact[\\/]/i.test(cmd) && /otoz-ops/i.test(cmd);
};

const WRITE_VERBS = /\b(rm|rmdir|del|erase|mv|move|cp|copy|xcopy|robocopy|touch|mkdir|ni|tee|truncate|chmod|chown|ln|patch|sed\s+-i|perl\s+-i|Set-Content|Add-Content|Out-File|Remove-Item|New-Item|Move-Item|Copy-Item|Rename-Item|Clear-Content|npm\s+(i|install|ci|update|uninstall)|composer\s+(require|install|update|remove)|artisan\s+(migrate|db:|key:generate|storage:link|wayfinder))\b|\bgit\b(\s+-[Cc]\s+\S+)*\s+(add|commit|push|checkout|switch|reset|restore|clean|merge|rebase|stash|tag|branch|rm|mv|apply|am|cherry-pick|revert|pull|fetch|init|config)\b|(^|[^<>2&])>{1,2}(?!&)/i;

function checkReadOnlyCommand(cmd) {
    if (mentionsReadOnly(cmd) && WRITE_VERBS.test(cmd)) {
        refuse('otoz-ops/otoz-ops and artifact/ are read-only references (CLAUDE.md). Read them, never change them.');
    }
}

function checkGit(cmd) {
    if (/\bgit\b[^|;&]*\bpush\b/i.test(cmd)) {
        refuse('git push is not allowed from this project. Push yourself when you decide to.');
    }
    if (/\bgit\b[^|;&]*(\s--force\b|\s--force-with-lease\b|\s--force-if-includes\b|\s-[a-z]*f[a-z]*\b)/i.test(cmd)
        && !/\bgit\s+(log|show|diff|status|grep|ls-files|rev-parse|bundle)\b/i.test(cmd)) {
        refuse('git force flags (--force, -f) are not allowed.');
    }
    if (/\bgit\b[^|;&]*\breset\s+--hard\b/i.test(cmd)) {
        refuse('git reset --hard discards work; use git revert or ask the user.');
    }
}

// A path that is the real .env (or .env.local, .env.production …), not .env.example.
const ENV_FILE = /(^|[\s"'=/\\:(])\.env(\.(?!example\b)[a-z0-9_-]+)?(?![\w.])/i;
const READ_VERBS = /\b(cat|type|more|less|head|tail|grep|egrep|findstr|sed|awk|cut|sort|uniq|strings|od|xxd|base64|bat|nl|wc|Get-Content|gc|Select-String|sls|Import-Csv|php\s+-r|node\s+-e|python|source|\.\s)\b/i;

function checkEnvCommand(cmd) {
    if (ENV_FILE.test(cmd) && READ_VERBS.test(cmd)) {
        refuse('reading or printing .env is not allowed (it holds secrets). Use .env.example for the variable names.');
    }
    if (/\bprintenv\b|(^|[;&|]\s*)env\s*($|[|;&])|\b(Get-ChildItem|gci|dir|ls)\s+env:|\$env:[A-Z_]*(KEY|PASSWORD|SECRET|TOKEN)/i.test(cmd)) {
        refuse('printing environment secrets is not allowed.');
    }
}

// Databases a command names: mysql -D x / --database=x / positional, USE x, DATABASE x, DB_DATABASE=x.
function checkDatabase(cmd) {
    const names = new Set();
    const hosts = new Set();
    const isMysqlCli = /\b(mysql|mariadb|mysqldump|mysqladmin|mysqlsh)(\.exe)?\b/i.test(cmd);

    for (const m of cmd.matchAll(/(?:\s-D\s*|--database[=\s]+)["']?([A-Za-z0-9_$-]+)/g)) names.add(m[1]);
    for (const m of cmd.matchAll(/\bDB_DATABASE\s*=\s*["']?([^\s"';&|]+)/gi)) names.add(m[1]);
    for (const m of cmd.matchAll(/\b(?:USE|DATABASE|SCHEMA)\s+(?:IF\s+(?:NOT\s+)?EXISTS\s+)?`?([A-Za-z0-9_$]+)`?/gi)) names.add(m[1]);
    for (const m of cmd.matchAll(/\bFROM\s+`?([A-Za-z0-9_$]+)`?\.`?[A-Za-z0-9_$]+/gi)) names.add(m[1]);
    for (const m of cmd.matchAll(/(?:\s-h\s*|--host[=\s]+|\bDB_HOST\s*=\s*)["']?([^\s"';&|]+)/g)) hosts.add(m[1]);

    if (isMysqlCli) {
        // Positional database after the options: mysql [opts] dbname
        const tail = cmd.split(/\b(?:mysql|mariadb|mysqldump)(?:\.exe)?["']?\s+/i)[1] || '';
        // Drop options and their values (-u user, -h host, -e "sql", --user=x …) first.
        const bare = tail
            .replace(/(^|\s)-[uhPDSe]\s*("[^"]*"|'[^']*'|\S+)/g, ' ')
            .replace(/(^|\s)--[a-z-]+(=("[^"]*"|'[^']*'|\S+))?/gi, ' ')
            .replace(/(^|\s)-[A-Za-z]\S*/g, ' ');
        const positional = bare.split(/\s+/).find((t) => /^[A-Za-z_][A-Za-z0-9_$]*$/.test(t));
        if (positional) names.add(positional);
    }

    for (const host of hosts) {
        if (!LOCAL_HOSTS.includes(host.toLowerCase())) {
            refuse(`database host "${host}" is not local. Only the local otoz_flow database may be used.`);
        }
    }
    for (const name of names) {
        if (!ALLOWED_DATABASES.includes(name.toLowerCase()) && !/^(:memory:|testing)$/i.test(name)) {
            refuse(`database "${name}" is not the local otoz_flow database (never the shared otoz database).`);
        }
    }
    if (isMysqlCli && names.size === 0) {
        refuse('name the database explicitly (mysql ... otoz_flow); only the local otoz_flow database may be used.');
    }
}

let raw = '';
process.stdin.on('data', (c) => (raw += c));
process.stdin.on('end', () => {
    let input;
    try {
        input = JSON.parse(raw || '{}');
    } catch {
        process.exit(0);
    }
    const tool = input.tool_name || '';
    const ti = input.tool_input || {};

    if (/^(Edit|Write|MultiEdit|NotebookEdit)$/.test(tool)) {
        const target = ti.file_path || ti.notebook_path || '';
        if (target && underReadOnly(target)) {
            refuse('otoz-ops/otoz-ops and artifact/ are read-only references (CLAUDE.md).');
        }
    }

    if (tool === 'Read') {
        const base = path.basename(String(ti.file_path || ''));
        if (/^\.env(\..+)?$/i.test(base) && !/^\.env\.example$/i.test(base)) {
            refuse('reading .env is not allowed (it holds secrets). Read .env.example instead.');
        }
    }

    if (tool === 'Bash' || tool === 'PowerShell') {
        const cmd = String(ti.command || '');
        checkReadOnlyCommand(cmd);
        checkGit(cmd);
        checkEnvCommand(cmd);
        checkDatabase(cmd);
    }

    if (/^mcp__(mysql|laravel-boost)__/.test(tool)) {
        checkDatabase(' ' + JSON.stringify(ti));
    }

    process.exit(0);
});
