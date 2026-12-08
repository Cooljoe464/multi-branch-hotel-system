<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import Pagination from '@/components/ui/pagination/Pagination.vue';

interface MenuItem {
    id: number;
    category: string;
    name: string;
    description: string | null;
    price: number;
    is_available: boolean;
    is_active: boolean;
    dietary_flags: string[] | null;
    sort_order: number;
    quantity: number;
    low_stock_threshold: number;
    stock_status: 'available' | 'almost_empty' | 'out_of_stock';
}

const props = defineProps<{
    menuItems: {
        data: MenuItem[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    filters: {
        category?: string;
        stock_status?: string;
    };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Menu Items', href: '/menu-items' },
        ],
    },
});

const showCreateModal = ref(false);
const selectedItem = ref<MenuItem | null>(null);
const showEditModal = ref(false);

const form = useForm({
    category: '',
    name: '',
    description: '',
    price: '',
    quantity: '',
    low_stock_threshold: '5',
    dietary_flags: [] as string[],
    sort_order: '0',
});

const editForm = useForm({
    name: '',
    description: '',
    price: '',
    quantity: '',
    low_stock_threshold: '5',
    is_active: true,
    dietary_flags: [] as string[],
    sort_order: '0',
});

const deleteForm = useForm();

const filterForm = ref({
    category: props.filters.category || '',
    stock_status: props.filters.stock_status || '',
});

const categoryBadge: Record<string, string> = {
    food: 'bg-orange-100 text-orange-800 border-orange-300 dark:bg-orange-900 dark:text-orange-300 dark:border-orange-700',
    drink: 'bg-blue-100 text-blue-800 border-blue-300 dark:bg-blue-900 dark:text-blue-300 dark:border-blue-700',
    laundry:
        'bg-purple-100 text-purple-800 border-purple-300 dark:bg-purple-900 dark:text-purple-300 dark:border-purple-700',
    service:
        'bg-teal-100 text-teal-800 border-teal-300 dark:bg-teal-900 dark:text-teal-300 dark:border-teal-700',
};

const stockStatusLabel: Record<string, string> = {
    available: 'In Stock',
    almost_empty: 'Almost Empty',
    out_of_stock: 'Out of Stock',
};

const stockStatusBadgeClass: Record<string, string> = {
    available:
        'border-green-300 bg-green-100 text-green-800 dark:border-green-700 dark:bg-green-900 dark:text-green-300',
    almost_empty:
        'border-amber-300 bg-amber-100 text-amber-800 dark:border-amber-700 dark:bg-amber-900 dark:text-amber-300',
    out_of_stock:
        'border-red-300 bg-red-100 text-red-800 dark:border-red-700 dark:bg-red-900 dark:text-red-300',
};

const stockStatusOf = (item: MenuItem): string =>
    item.stock_status || (item.quantity > 0 ? 'available' : 'out_of_stock');

import { formatCurrency, getCurrencySymbol } from '@/lib/format';
const page = usePage();
const branchSymbol = computed(
    () => page.props.branch?.current?.currency_symbol || '$',
);
const resolveSymbol = (code?: string) =>
    getCurrencySymbol(code || 'NGN') || branchSymbol.value;
const formatPrice = (cents: number, currencyCode?: string) =>
    formatCurrency(cents, resolveSymbol(currencyCode));

const submitCreate = () => {
    form.transform((data) => ({
        ...data,
        price: parseInt(data.price) || 0,
        quantity: parseInt(data.quantity) || 0,
        low_stock_threshold: parseInt(data.low_stock_threshold) || 5,
        sort_order: parseInt(data.sort_order) || 0,
    }));
    form.post('/menu-items', {
        onSuccess: () => {
            showCreateModal.value = false;
            form.reset();
        },
    });
};

const openEdit = (item: MenuItem) => {
    selectedItem.value = item;
    editForm.name = item.name;
    editForm.description = item.description || '';
    editForm.price = String(item.price);
    editForm.quantity = String(item.quantity);
    editForm.low_stock_threshold = String(item.low_stock_threshold);
    editForm.is_active = item.is_active;
    editForm.dietary_flags = item.dietary_flags || [];
    editForm.sort_order = String(item.sort_order);
    showEditModal.value = true;
};

const submitEdit = () => {
    if (!selectedItem.value) return;
    editForm.transform((data) => ({
        ...data,
        price: parseInt(data.price) || 0,
        quantity: parseInt(data.quantity) || 0,
        low_stock_threshold: parseInt(data.low_stock_threshold) || 5,
        sort_order: parseInt(data.sort_order) || 0,
    }));
    editForm.put(`/menu-items/${selectedItem.value.id}`, {
        onSuccess: () => {
            showEditModal.value = false;
            selectedItem.value = null;
        },
    });
};

const deleteItem = (item: MenuItem) => {
    if (confirm(`Delete ${item.name}?`)) {
        deleteForm.delete(`/menu-items/${item.id}`);
    }
};

const applyFilters = () => {
    router.get('/menu-items', filterForm.value, {
        preserveState: true,
        replace: true,
    });
};

const goToPage = (page: number) => {
    router.get(
        '/menu-items',
        { ...filterForm.value, page },
        { preserveState: true, replace: true },
    );
};
</script>

<template>
    <Head title="Menu Items" />
    <div class="p-6">
        <div class="mb-6 flex items-center justify-between">
            <h1 class="text-foreground text-2xl font-bold">Menu Items</h1>
            <Button @click="showCreateModal = true">Add Menu Item</Button>
        </div>

        <div class="mb-4 flex flex-col gap-4 sm:flex-row">
            <Select
                v-model="filterForm.category"
                class="sm:max-w-xs"
                aria-label="Filter by category"
                @update:model-value="applyFilters"
            >
                <SelectTrigger>
                    <SelectValue placeholder="All Categories" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="food">Food</SelectItem>
                    <SelectItem value="drink">Drink</SelectItem>
                    <SelectItem value="laundry">Laundry</SelectItem>
                    <SelectItem value="service">Service</SelectItem>
                </SelectContent>
            </Select>
            <Select
                v-model="filterForm.stock_status"
                class="sm:max-w-xs"
                aria-label="Filter by stock status"
                @update:model-value="applyFilters"
            >
                <SelectTrigger>
                    <SelectValue placeholder="All Stock" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="available">Available</SelectItem>
                    <SelectItem value="almost_empty">Almost Empty</SelectItem>
                    <SelectItem value="out_of_stock">Out of Stock</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="border-border rounded-lg border">
            <table class="w-full caption-bottom text-sm">
                <thead class="bg-muted/50">
                    <tr>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Name
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Category
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Price
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Quantity
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Status
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-left font-medium"
                        >
                            Active
                        </th>
                        <th
                            class="text-muted-foreground h-12 px-4 text-right font-medium"
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in menuItems.data"
                        :key="item.id"
                        class="border-border hover:bg-muted/50 border-t"
                    >
                        <td class="text-foreground p-4 font-medium">
                            {{ item.name }}
                        </td>
                        <td class="p-4">
                            <Badge
                                :class="categoryBadge[item.category]"
                                variant="outline"
                                class="capitalize"
                                >{{ item.category }}</Badge
                            >
                        </td>
                        <td class="text-foreground p-4">
                            {{ formatPrice(item.price) }}
                        </td>
                        <td class="text-foreground p-4 font-medium">
                            {{ item.quantity }}
                        </td>
                        <td class="p-4">
                            <Badge
                                :class="
                                    stockStatusBadgeClass[
                                        stockStatusOf(item)
                                    ] ?? stockStatusBadgeClass.available
                                "
                                variant="outline"
                            >
                                {{ stockStatusLabel[stockStatusOf(item)] }}
                            </Badge>
                        </td>
                        <td class="p-4">
                            <Badge
                                :class="
                                    item.is_active
                                        ? 'border-green-300 bg-green-100 text-green-800 dark:border-green-700 dark:bg-green-900 dark:text-green-300'
                                        : 'bg-muted text-muted-foreground border-border'
                                "
                                variant="outline"
                            >
                                {{ item.is_active ? 'Active' : 'Inactive' }}
                            </Badge>
                        </td>
                        <td class="p-4 text-right">
                            <div class="flex justify-end gap-1">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="openEdit(item)"
                                    >Edit</Button
                                >
                                <Button
                                    variant="destructive"
                                    size="sm"
                                    aria-label="Delete menu item"
                                    :disabled="deleteForm.processing"
                                    @click="deleteItem(item)"
                                    >×</Button
                                >
                            </div>
                        </td>
                    </tr>
                    <tr v-if="menuItems.data.length === 0">
                        <td
                            colspan="7"
                            class="text-muted-foreground p-4 text-center"
                        >
                            No menu items found.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            <Pagination
                :data="menuItems"
                label="menu items"
                @page-change="goToPage"
            />
        </div>

        <!-- Create Modal -->
        <Dialog :open="showCreateModal" @update:open="showCreateModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add Menu Item</DialogTitle>
                </DialogHeader>
                <form id="create-menu-form" @submit.prevent="submitCreate">
                    <div class="space-y-4">
                        <div class="grid gap-2">
                            <Label>Category</Label>
                            <Select
                                v-model="form.category"
                                aria-label="Category"
                            >
                                <SelectTrigger>
                                    <SelectValue
                                        placeholder="Select category"
                                    />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="food">Food</SelectItem>
                                    <SelectItem value="drink">Drink</SelectItem>
                                    <SelectItem value="laundry"
                                        >Laundry</SelectItem
                                    >
                                    <SelectItem value="service"
                                        >Service</SelectItem
                                    >
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="grid gap-2">
                            <Label for="item-name">Name</Label>
                            <Input
                                id="item-name"
                                v-model="form.name"
                                type="text"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="item-desc">Description</Label>
                            <Input
                                id="item-desc"
                                v-model="form.description"
                                type="text"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="item-price">Price (cents)</Label>
                                <Input
                                    id="item-price"
                                    v-model="form.price"
                                    type="number"
                                    min="0"
                                    required
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="item-quantity">Quantity</Label>
                                <Input
                                    id="item-quantity"
                                    v-model="form.quantity"
                                    type="number"
                                    min="0"
                                    required
                                />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="item-threshold"
                                >Low Stock Threshold</Label
                            >
                            <Input
                                id="item-threshold"
                                v-model="form.low_stock_threshold"
                                type="number"
                                min="0"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="item-sort">Sort Order</Label>
                            <Input
                                id="item-sort"
                                v-model="form.sort_order"
                                type="number"
                                min="0"
                            />
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <div class="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            @click="showCreateModal = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            form="create-menu-form"
                            :disabled="form.processing"
                            >Create</Button
                        >
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Edit Modal -->
        <Dialog :open="showEditModal" @update:open="showEditModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit {{ selectedItem?.name }}</DialogTitle>
                </DialogHeader>
                <form id="edit-menu-form" @submit.prevent="submitEdit">
                    <div class="space-y-4">
                        <div class="grid gap-2">
                            <Label for="edit-name">Name</Label>
                            <Input
                                id="edit-name"
                                v-model="editForm.name"
                                type="text"
                                required
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-desc">Description</Label>
                            <Input
                                id="edit-desc"
                                v-model="editForm.description"
                                type="text"
                            />
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="grid gap-2">
                                <Label for="edit-price">Price (cents)</Label>
                                <Input
                                    id="edit-price"
                                    v-model="editForm.price"
                                    type="number"
                                    min="0"
                                    required
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="edit-quantity">Quantity</Label>
                                <Input
                                    id="edit-quantity"
                                    v-model="editForm.quantity"
                                    type="number"
                                    min="0"
                                    required
                                />
                            </div>
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-threshold"
                                >Low Stock Threshold</Label
                            >
                            <Input
                                id="edit-threshold"
                                v-model="editForm.low_stock_threshold"
                                type="number"
                                min="0"
                            />
                        </div>
                        <div class="grid gap-2">
                            <Label for="edit-sort">Sort Order</Label>
                            <Input
                                id="edit-sort"
                                v-model="editForm.sort_order"
                                type="number"
                                min="0"
                            />
                        </div>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2">
                                <input
                                    v-model="editForm.is_active"
                                    type="checkbox"
                                    class="rounded"
                                />
                                <span class="text-foreground text-sm"
                                    >Active</span
                                >
                            </label>
                        </div>
                    </div>
                </form>
                <DialogFooter>
                    <div class="flex justify-end gap-2">
                        <Button variant="outline" @click="showEditModal = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            form="edit-menu-form"
                            :disabled="editForm.processing"
                            >Save</Button
                        >
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
