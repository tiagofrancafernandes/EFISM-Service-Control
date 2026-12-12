import { resolve } from 'node:path';
import { defineEventHandler, getRequestURL, proxyRequest } from 'h3';

export default defineEventHandler((event) => {
    if (!import.meta.dev) {
        return;
    }

    const url = getRequestURL(event);

    if (url.pathname !== '/__open-in-editor') {
        return;
    }

    const baseUrl = process.env.OPEN_IN_EDITOR_URL || 'http://host.docker.internal:3333';
    const target = new URL(baseUrl);
    target.search = url.search;
    target.searchParams.set('project_root', resolve(process.cwd(), '../..'));
    target.searchParams.set('editor', process.env.LAUNCH_EDITOR || 'code');
    target.searchParams.set('dry_run', '0');

    return proxyRequest(event, target.toString());
});
