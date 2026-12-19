<script setup lang="ts">
const page = usePage();

const currentTab = computed(() => {
    const url = new URL(page.url, "http://placeholder");
    if (url.pathname.endsWith("/sales")) return "sales";

    return url.searchParams.get("tab") ?? "buy";
});

const tabs = computed(() => [
    {
        key: "buy",
        label: "Buy Listings",
        mobileLabel: "Buying",
        href: route("home", { tab: "buy" }),
    },
    {
        key: "sell",
        label: "Sell Listings",
        mobileLabel: "Selling",
        href: route("home", { tab: "sell" }),
    },
    {
        key: "sales",
        label: "Recent Sales",
        mobileLabel: "Sales",
        href: route("sales.index"),
    },
    {
        key: "favorites",
        label: "Favorites",
        mobileLabel: "Favorites",
        href: route("home", { tab: "favorites" }),
    },
]);
</script>

<template>
    <div class="relative z-10 mb-[-2px] flex flex-row">
        <Link
            v-for="tab in tabs"
            :key="tab.key"
            :href="tab.href"
            preserve-scroll
            class="px-4 py-3 font-bold"
            :class="{
                'border-2 border-b-0 border-[#382418] bg-black':
                    currentTab === tab.key,
            }"
        >
            <span class="sm:hidden">{{ tab.mobileLabel }}</span>

            <span class="hidden sm:inline">{{ tab.label }}</span>
        </Link>
    </div>
</template>
