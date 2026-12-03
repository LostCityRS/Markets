import "@inertiajs/vue3";
import { Page } from "@inertiajs/core";

declare module "@inertiajs/vue3" {
    export declare function usePage(): Page<Data.Shared.SharedData & {
        market: { world: 2004 | 2005; otherUrl: string | null; splitAt: string | null };
    }>;
}
