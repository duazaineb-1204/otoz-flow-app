#!/usr/bin/env node
/**
 * PreToolUse (Bash/PowerShell): before any `git commit`, run
 * `composer run ci:check` and refuse the commit (exit 2) if it fails.
 * The last lines of the output are shown, never .env contents.
 */
const { spawnSync } = require('child_process');
const fs = require('fs');
const path = require('path');

let raw = '';
process.stdin.on('data', (c) => (raw += c));
process.stdin.on('end', () => {
    let input = {};
    try {
        input = JSON.parse(raw || '{}');
    } catch {
        process.exit(0);
    }
    const cmd = String((input.tool_input || {}).command || '');

    if (!/\bgit\b[^|;&]*\bcommit\b/i.test(cmd) || /--dry-run\b/.test(cmd)) {
        process.exit(0);
    }

    const project = process.env.CLAUDE_PROJECT_DIR || process.cwd();
    const local = process.env.LOCALAPPDATA || '';
    const phpDir = (() => {
        const base = path.join(local, 'Microsoft', 'WinGet', 'Packages');
        try {
            const dir = fs.readdirSync(base).find((d) => /^PHP\.PHP\.NTS\.8\.3/i.test(d));
            return dir ? path.join(base, dir) : '';
        } catch {
            return '';
        }
    })();
    const composer = path.join(local, 'Composer', 'bin', 'composer.phar');
    const env = { ...process.env, PATH: [phpDir, process.env.PATH].filter(Boolean).join(path.delimiter) };

    const run = fs.existsSync(composer)
        ? spawnSync('php', [composer, 'run', 'ci:check'], { cwd: project, env, encoding: 'utf8', shell: process.platform === 'win32' })
        : spawnSync('composer', ['run', 'ci:check'], { cwd: project, env, encoding: 'utf8', shell: true });

    if (run.status === 0) {
        process.exit(0);
    }

    const out = `${run.stdout || ''}\n${run.stderr || ''}`.replace(/\x1b\[[0-9;]*m/g, '');
    const tail = out.split('\n').filter((l) => l.trim()).slice(-15).join('\n');
    process.stderr.write(`Blocked: composer run ci:check failed, so the commit was refused. Fix it and commit again.\n${tail}\n`);
    process.exit(2);
});
