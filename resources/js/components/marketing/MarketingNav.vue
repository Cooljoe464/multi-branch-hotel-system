<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Menu, Moon, Sun } from '@lucide/vue';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useAppearance } from '@/composables/useAppearance';
import MarketingWordmark from './MarketingWordmark.vue';
import { home, login } from '@/routes';
import { contact, pricing, security } from '@/routes/marketing';

type NavItem = {
    label: string;
    href?: string;
    route?: string;
};

const open = ref(false);

const marketing = computed(
    () => usePage().props.marketing as Record<string, any> | undefined,
);
const nav = computed<NavItem[]>(() => marketing.value?.nav ?? []);

const routeMap: Record<string, string> = {
    pricing: pricing().url,
    security: security().url,
    contact: contact().url,
};

function hrefFor(item: NavItem): string | undefined {
    if (!item.route) {
        return item.href;
    }

    return routeMap[item.route];
}

const { resolvedAppearance, updateAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');

function toggleTheme() {
    updateAppearance(isDark.value ? 'light' : 'dark');
}
</script>

<template>
    <header
        class="border-line/70 bg-canvas/85 sticky top-0 z-40 border-b backdrop-blur-xl"
    >
        <div
            class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-5 lg:px-8"
        >
            <Link :href="home()" :aria-label="marketing?.brand?.name">
                <MarketingWordmark />
            </Link>

            <nav class="hidden items-center gap-8 lg:flex" aria-label="Main">
                <template v-for="item in nav" :key="item.label">
                    <a
                        v-if="item.href?.startsWith('/#')"
                        :href="item.href"
                        class="text-ink-soft hover:text-ink text-sm transition"
                    >
                        {{ item.label }}
                    </a>
                    <Link
                        v-else
                        :href="hrefFor(item)"
                        class="text-ink-soft hover:text-ink text-sm transition"
                    >
                        {{ item.label }}
                    </Link>
                </template>
            </nav>

            <div class="hidden items-center gap-2 lg:flex">
                <button
                    type="button"
                    class="border-line text-ink-soft hover:border-ink/30 hover:text-ink focus-visible:ring-brass flex size-9 items-center justify-center rounded-full border transition focus-visible:ring-2 focus-visible:outline-none"
                    :aria-label="
                        isDark ? 'Switch to light mode' : 'Switch to dark mode'
                    "
                    @click="toggleTheme"
                >
                    <Sun v-if="isDark" class="size-4" />
                    <Moon v-else class="size-4" />
                </button>
                <Link
                    :href="login()"
                    class="text-ink-soft hover:text-ink rounded-full px-4 py-2 text-sm font-medium transition"
                >
                    Log in
                </Link>
                <Link
                    :href="contact()"
                    class="bg-ink text-canvas hover:bg-palm focus-visible:ring-brass rounded-full px-5 py-2.5 text-sm font-medium transition focus-visible:ring-2 focus-visible:outline-none"
                >
                    Book a demo
                </Link>
            </div>

            <div class="flex items-center gap-2 lg:hidden">
                <button
                    type="button"
                    class="border-line text-ink-soft flex size-9 items-center justify-center rounded-full border"
                    :aria-label="
                        isDark ? 'Switch to light mode' : 'Switch to dark mode'
                    "
                    @click="toggleTheme"
                >
                    <Sun v-if="isDark" class="size-4" />
                    <Moon v-else class="size-4" />
                </button>
                <Sheet v-model:open="open">
                    <SheetTrigger as-child>
                        <button
                            type="button"
                            class="border-line text-ink flex size-9 items-center justify-center rounded-full border"
                            aria-label="Open menu"
                        >
                            <Menu class="size-4" />
                        </button>
                    </SheetTrigger>
                    <SheetContent
                        side="right"
                        class="border-line bg-canvas text-ink w-full max-w-xs p-6"
                    >
                        <SheetHeader>
                            <SheetTitle class="text-left">
                                <MarketingWordmark />
                            </SheetTitle>
                        </SheetHeader>
                        <nav
                            class="mt-8 flex flex-col gap-1"
                            aria-label="Mobile"
                        >
                            <template v-for="item in nav" :key="item.label">
                                <a
                                    v-if="item.href?.startsWith('/#')"
                                    :href="item.href"
                                    class="text-ink hover:bg-brass-soft rounded-lg px-3 py-3 text-base transition"
                                    @click="open = false"
                                >
                                    {{ item.label }}
                                </a>
                                <Link
                                    v-else
                                    :href="hrefFor(item)"
                                    class="text-ink hover:bg-brass-soft rounded-lg px-3 py-3 text-base transition"
                                    @click="open = false"
                                >
                                    {{ item.label }}
                                </Link>
                            </template>
                        </nav>
                        <div
                            class="border-line mt-8 flex flex-col gap-2 border-t pt-6"
                        >
                            <Link
                                :href="login()"
                                class="border-line text-ink rounded-full border px-4 py-2.5 text-center text-sm font-medium"
                                @click="open = false"
                            >
                                Log in
                            </Link>
                            <Link
                                :href="contact()"
                                class="bg-ink text-canvas rounded-full px-4 py-2.5 text-center text-sm font-medium"
                                @click="open = false"
                            >
                                Book a demo
                            </Link>
                        </div>
                    </SheetContent>
                </Sheet>
            </div>
        </div>
    </header>
</template>
