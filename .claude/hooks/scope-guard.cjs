#!/usr/bin/env node
/**
 * Per-agent edit scope (subagent frontmatter hook). Usage:
 *   node .claude/hooks/scope-guard.cjs app database routes tests
 * Refuses (exit 2) an Edit/Write whose file is not inside one of the
 * given folders of the project.
 */
const path = require('path');

const allowed = process.argv.slice(2);
const project = path.resolve(process.env.CLAUDE_PROJECT_DIR || process.cwd());
const norm = (p) => path.resolve(project, p).replace(/\\/g, '/').toLowerCase();

let raw = '';
process.stdin.on('data', (c) => (raw += c));
process.stdin.on('end', () => {
    let input = {};
    try {
        input = JSON.parse(raw || '{}');
    } catch {
        process.exit(0);
    }
    const ti = input.tool_input || {};
    const target = ti.file_path || ti.notebook_path;

    if (!target) {
        process.exit(0);
    }

    const file = norm(target);
    const ok = allowed.some((dir) => {
        const root = norm(dir);
        return file === root || file.startsWith(root + '/');
    });

    if (!ok) {
        process.stderr.write(`Blocked by agent scope: this agent may edit only ${allowed.map((d) => d + '/').join(', ')} (tried ${target}).\n`);
        process.exit(2);
    }
    process.exit(0);
});
