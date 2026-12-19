export function marketRoutes<T extends { routes: Record<string, unknown> }>(manifest: T, url: string): T {
    // Legacy URLs belong to 2004, but the unprefixed home page redirects to 2005 after launch.
    const world = url.match(/^\/(2004|2005)(?:[/?]|$)/)?.[1] ?? "2004";

    const prefix = `market.${world}.`;
    const routes = { ...manifest.routes };
    for (const [name, route] of Object.entries(manifest.routes)) {
        if (name.startsWith(prefix)) routes[name.slice(prefix.length)] = route;
    }
    return { ...manifest, routes };
}
