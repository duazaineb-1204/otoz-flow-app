#!/usr/bin/env node
/**
 * Starts each server in .mcp.json, does the MCP handshake (initialize,
 * tools/list) and prints how many tools it offers.
 *   node .claude/hooks/check-mcp.cjs [server ...]
 * Environment placeholders like ${OTOZ_FLOW_RO_PASSWORD} are filled from
 * your environment and never printed.
 */
const { spawn } = require('child_process');
const path = require('path');
const fs = require('fs');

const project = path.resolve(__dirname, '..', '..');
const servers = JSON.parse(fs.readFileSync(path.join(project, '.mcp.json'), 'utf8')).mcpServers;
const only = process.argv.slice(2);
const expand = (v) => String(v).replace(/\$\{([A-Z0-9_]+)\}/g, (_, k) => process.env[k] ?? '');

function check(name, def) {
    return new Promise((resolve) => {
        const missing = Object.values(def.env || {}).join(' ').match(/\$\{([A-Z0-9_]+)\}/g)?.filter((m) => !process.env[m.slice(2, -1)]);
        const env = { ...process.env, ...Object.fromEntries(Object.entries(def.env || {}).map(([k, v]) => [k, expand(v)])) };
        const child = spawn(def.command, def.args || [], { cwd: project, env, shell: process.platform === 'win32' });
        let buf = '';
        const done = (msg) => {
            clearTimeout(timer);
            child.kill();
            resolve(`${name}: ${msg}${missing?.length ? ` (missing env: ${missing.join(', ')})` : ''}`);
        };
        const timer = setTimeout(() => done('no answer within 90 s'), 90000);
        const send = (msg) => child.stdin.write(JSON.stringify({ jsonrpc: '2.0', ...msg }) + '\n');

        child.stdout.on('data', (d) => {
            buf += d;
            let i;
            while ((i = buf.indexOf('\n')) >= 0) {
                const line = buf.slice(0, i).trim();
                buf = buf.slice(i + 1);
                if (!line.startsWith('{')) continue;
                const msg = JSON.parse(line);
                if (msg.id === 1) {
                    if (msg.error) return done(`initialize failed: ${msg.error.message}`);
                    send({ method: 'notifications/initialized' });
                    send({ id: 2, method: 'tools/list' });
                } else if (msg.id === 2) {
                    if (msg.error) return done(`tools/list failed: ${msg.error.message}`);
                    const tools = msg.result.tools.map((t) => t.name);
                    return done(`connected, ${tools.length} tools (${tools.join(", ")})`);
                }
            }
        });
        child.on('exit', (code) => done(`exited with code ${code} before answering`));
        send({ id: 1, method: 'initialize', params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'otoz-flow-check', version: '1' } } });
    });
}

(async () => {
    for (const [name, def] of Object.entries(servers)) {
        if (only.length && !only.includes(name)) continue;
        console.log(await check(name, def));
    }
    process.exit(0);
})();
