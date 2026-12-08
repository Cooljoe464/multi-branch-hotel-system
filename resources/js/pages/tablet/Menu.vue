<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, usePage, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

interface MenuItem {
    id: number;
    name: string;
    price: number;
    description: string | null;
    dietary_flags: string[] | null;
    image_url: string | null;
    is_available?: boolean;
    quantity?: number;
    stock_status?: 'available' | 'almost_empty' | 'out_of_stock';
}
interface TabletSession {
    id: number;
    confirmation_number: string;
    room: { number: string };
}

const props = defineProps<{
    menuItems: Record<string, MenuItem[]>;
    session: TabletSession;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Menu', href: '#' }] } });

const cart = ref<
    {
        menu_item_id: number;
        name: string;
        quantity: number;
        unit_price: number;
    }[]
>([]);
const activeCategory = ref(Object.keys(props.menuItems)[0] || 'food');

const addToCart = (item: MenuItem) => {
    if (item.is_available === false) return;
    if (item.stock_status === 'out_of_stock') return;
    const existing = cart.value.find((c) => c.menu_item_id === item.id);
    if (existing) {
        existing.quantity++;
    } else {
        cart.value.push({
            menu_item_id: item.id,
            name: item.name,
            quantity: 1,
            unit_price: item.price,
        });
    }
};

const removeFromCart = (index: number) => {
    cart.value.splice(index, 1);
};

const total = () =>
    cart.value.reduce((sum, item) => sum + item.unit_price * item.quantity, 0);

const orderForm = useForm({
    session_id: props.session.id,
    items: [] as Array<{ menu_item_id: number; quantity: number }>,
    payment_method: 'room_charge',
});

orderForm.transform((data) => ({
    ...data,
    items: cart.value.map((c) => ({
        menu_item_id: c.menu_item_id,
        quantity: c.quantity,
    })),
}));

const submitOrder = () => {
    if (cart.value.length === 0) return;
    orderForm.post('/tablet/orders');
};

import { formatCurrency, getCurrencySymbol } from '@/lib/format';
const page = usePage();
const branchSymbol = computed(
    () => page.props.branch?.current?.currency_symbol || '$',
);
const resolveSymbol = (code?: string) =>
    getCurrencySymbol(code || 'NGN') || branchSymbol.value;
const formatPrice = (cents: number, currencyCode?: string) =>
    formatCurrency(cents, resolveSymbol(currencyCode));

let echo: any = null;

onMounted(() => {
    if (
        typeof window !== 'undefined' &&
        typeof window.initEcho === 'function'
    ) {
        echo = window.initEcho();
        echo.channel(`branch.${props.session.id}.menu`).listen(
            '.menu.stock.toggled',
            (data: any) => {
                const categories = Object.values(props.menuItems).flat();
                const item = categories.find((m: MenuItem) => m.id === data.id);
                if (item) {
                    item.is_available = data.is_available;
                    item.quantity = data.quantity;
                    item.stock_status = data.stock_status;
                }
            },
        );
    }
});

onUnmounted(() => {
    if (echo) echo.disconnect();
});
</script>

<template>
    <Head title="Tablet Menu" />
    <div class="bg-background min-h-screen p-4">
        <div class="mb-4 text-center">
            <h1 class="text-foreground text-2xl font-bold">
                Room {{ session.room?.number }} - Menu
            </h1>
        </div>

        <div class="mb-4 flex gap-2 overflow-x-auto pb-2">
            <Button
                v-for="(items, cat) in menuItems"
                :key="cat"
                :variant="activeCategory === cat ? 'default' : 'outline'"
                @click="activeCategory = cat as string"
                class="whitespace-nowrap capitalize"
                >{{ cat }}</Button
            >
        </div>

        <div class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <button
                v-for="item in menuItems[activeCategory] || []"
                :key="item.id"
                @click="addToCart(item)"
                :disabled="
                    item.is_available === false ||
                    item.stock_status === 'out_of_stock'
                "
                class="bg-card border-border rounded-lg border p-3 text-left transition-shadow hover:shadow-md disabled:opacity-50"
            >
                <div class="text-foreground font-medium">{{ item.name }}</div>
                <div class="text-muted-foreground text-sm">
                    {{ formatPrice(item.price) }}
                </div>
                <div
                    v-if="item.stock_status === 'almost_empty'"
                    class="mt-1 text-xs font-medium text-amber-600"
                >
                    Only {{ item.quantity }} left
                </div>
                <div v-if="item.dietary_flags?.length" class="mt-1 flex gap-1">
                    <Badge
                        v-for="flag in item.dietary_flags"
                        :key="flag"
                        variant="outline"
                        class="text-xs"
                        >{{ flag }}</Badge
                    >
                </div>
            </button>
        </div>

        <div
            v-if="cart.length > 0"
            class="bg-card border-border fixed right-0 bottom-0 left-0 border-t p-4 shadow-lg"
        >
            <div class="mx-auto max-w-lg">
                <div
                    v-for="(item, i) in cart"
                    :key="i"
                    class="flex items-center justify-between py-1"
                >
                    <span class="text-foreground"
                        >{{ item.name }} x{{ item.quantity }}</span
                    >
                    <div class="flex items-center gap-2">
                        <span class="text-muted-foreground">{{
                            formatPrice(item.unit_price * item.quantity)
                        }}</span
                        ><Button
                            variant="ghost"
                            size="sm"
                            @click="removeFromCart(i)"
                            >×</Button
                        >
                    </div>
                </div>
                <div
                    class="border-border mt-2 flex justify-between border-t pt-2 font-bold"
                >
                    <span>Total</span><span>{{ formatPrice(total()) }}</span>
                </div>
                <Button
                    class="mt-2 w-full"
                    :disabled="orderForm.processing"
                    @click="submitOrder"
                    >Order & Charge to Room</Button
                >
            </div>
        </div>
    </div>
</template>
