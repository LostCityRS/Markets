export function marketRoutes<T extends { routes: Record<string, unknown> }>(manifest: T, url: string): T {
    const world = url.match(/^\/(2004|2005)(?:[/?]|$)/)?.[1];
    if (!world) return manifest;

    const prefix = `market.${world}.`;
    const routes = { ...manifest.routes };
    for (const [name, route] of Object.entries(manifest.routes)) {
        if (name.startsWith(prefix)) routes[name.slice(prefix.length)] = route;
    }
    return { ...manifest, routes };
}
