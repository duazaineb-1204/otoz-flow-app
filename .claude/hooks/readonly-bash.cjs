#!/usr/bin/env node
/**
 * Read-only shell for qa-tester and reviewer (subagent frontmatter hook).
 * Allows reading, git inspection, tests and ci:check; refuses commands
 * that write files or change git state.
 */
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

    const writes = /\b(rm|rmdir|del|mv|move|cp|copy|touch|mkdir|tee|truncate|chmod|sed\s+-i|perl\s+-i|Set-Content|Add-Content|Out-File|Remove-Item|New-Item|Move-Item|Copy-Item|npm\s+(i|install|ci|update|uninstall)|composer\s+(require|install|update|remove)|artisan\s+(migrate|db:seed|db:wipe|make:|key:generate|tinker)|git\s+(add|commit|push|checkout|switch|reset|restore|clean|merge|rebase|stash|tag|branch\s+-[dDmM]|rm|mv|apply|am|cherry-pick|revert|pull|fetch|config))\b|(^|[^<>2&])>{1,2}(?!&)(?!\s*\/dev\/null)/i;

    if (writes.test(cmd)) {
        process.stderr.write('Blocked: this agent is read-only. It may read, inspect git, run tests and ci:check, but not change files or git state.\n');
        process.exit(2);
    }
    process.exit(0);
});
