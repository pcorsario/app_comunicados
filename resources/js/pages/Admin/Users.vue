<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Search, Trash2, UserRound, X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Usuarios', href: '/admin/users' },
        ],
    },
});

type Career = { id: number; name: string };

type UserRecord = {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'coordinador';
    active: boolean;
    careers: Career[];
};

const page = usePage();
const firstError = computed(() => Object.values((page.props.errors ?? {}) as Record<string, string>)[0] ?? '');

const props = defineProps<{
    users: UserRecord[];
    careers: Career[];
}>();

const search = ref('');
const showModal = ref(false);
const editingUser = ref<UserRecord | null>(null);
const saving = ref(false);

const form = reactive({
    name: '',
    email: '',
    role: 'coordinador' as 'admin' | 'coordinador',
    active: true,
    password: '',
    password_confirmation: '',
    careers: [] as number[],
});

const filteredUsers = computed(() => {
    const term = search.value.trim().toLowerCase();

    if (term === '') {
        return props.users;
    }

    return props.users.filter((user) =>
        [user.name, user.email, user.role]
            .join(' ')
            .toLowerCase()
            .includes(term),
    );
});

function openCreate(): void {
    editingUser.value = null;
    Object.assign(form, {
        name: '',
        email: '',
        role: 'coordinador',
        active: true,
        password: '',
        password_confirmation: '',
        careers: [],
    });
    showModal.value = true;
}

function openEdit(user: UserRecord): void {
    editingUser.value = user;
    Object.assign(form, {
        name: user.name,
        email: user.email,
        role: user.role,
        active: user.active,
        password: '',
        password_confirmation: '',
        careers: user.careers.map((career) => career.id),
    });
    showModal.value = true;
}

function toggleCareer(id: number): void {
    const index = form.careers.indexOf(id);

    if (index >= 0) {
        form.careers.splice(index, 1);
    } else {
        form.careers.push(id);
    }
}

function save(): void {
    saving.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            toast.success(
                editingUser.value === null
                    ? 'Usuario creado.'
                    : 'Usuario actualizado.',
            );
        },
        onError: () => toast.error('Revisa los datos del usuario.'),
        onFinish: () => {
            saving.value = false;
        },
    };

    if (editingUser.value === null) {
        router.post('/admin/users', { ...form }, options);
    } else {
        router.put(`/admin/users/${editingUser.value.id}`, { ...form }, options);
    }
}

function destroy(user: UserRecord): void {
    if (!window.confirm(`¿Eliminar al usuario ${user.name}?`)) {
        return;
    }

    router.delete(`/admin/users/${user.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success('Usuario eliminado.'),
    });
}
</script>

<template>
    <Head title="Usuarios" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-[#2A0E4F]">Usuarios</h1>
                <p class="text-xs text-slate-500">
                    Coordinadores y administradores con acceso al generador.
                </p>
            </div>
            <button
                type="button"
                class="flex items-center gap-1.5 rounded-lg bg-[#E5A91A] px-3 py-2 text-xs font-extrabold text-[#2A0E4F] transition hover:bg-[#F3BA2F]"
                @click="openCreate"
            >
                <Plus class="h-4 w-4" />
                Nuevo usuario
            </button>
        </div>

        <div class="relative max-w-md">
            <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
            <input
                v-model="search"
                type="search"
                placeholder="Buscar por nombre, correo o rol..."
                class="w-full rounded-xl border border-slate-300 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
            />
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-[10px] tracking-wider text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-3 font-extrabold">Usuario</th>
                        <th class="px-4 py-3 font-extrabold">Rol</th>
                        <th class="px-4 py-3 font-extrabold">Carreras</th>
                        <th class="px-4 py-3 font-extrabold">Estado</th>
                        <th class="px-4 py-3 text-right font-extrabold">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="user in filteredUsers" :key="user.id" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <div class="flex h-8 w-8 items-center justify-center rounded-full bg-[#F8F6FB] text-[#4C2282]">
                                    <UserRound class="h-4 w-4" />
                                </div>
                                <div>
                                    <div class="font-bold text-slate-800">{{ user.name }}</div>
                                    <div class="text-xs text-slate-500">{{ user.email }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span
                                class="rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase"
                                :class="
                                    user.role === 'admin'
                                        ? 'bg-[#2A0E4F] text-[#F3BA2F]'
                                        : 'bg-purple-100 text-[#4C2282]'
                                "
                            >
                                {{ user.role }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex max-w-md flex-wrap gap-1">
                                <span
                                    v-for="career in user.careers"
                                    :key="career.id"
                                    class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600"
                                >
                                    {{ career.name }}
                                </span>
                                <span v-if="user.careers.length === 0" class="text-xs text-slate-400">
                                    Todas (admin)
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span
                                class="text-[11px] font-bold"
                                :class="user.active ? 'text-emerald-600' : 'text-slate-400'"
                            >
                                {{ user.active ? 'Activo' : 'Inactivo' }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1.5">
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-200 p-1.5 text-slate-500 transition hover:border-[#4C2282] hover:text-[#4C2282]"
                                    @click="openEdit(user)"
                                >
                                    <Pencil class="h-3.5 w-3.5" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-200 p-1.5 text-slate-500 transition hover:border-red-300 hover:text-red-600"
                                    @click="destroy(user)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="filteredUsers.length === 0">
                        <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">
                            No se encontraron usuarios.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm"
        @click.self="showModal = false"
    >
        <div class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-2xl">
            <div class="sticky top-0 flex items-center justify-between border-b-4 border-[#E5A91A] bg-[#2A0E4F] px-5 py-3.5 text-white">
                <h3 class="text-sm font-bold tracking-wider uppercase">
                    {{ editingUser === null ? 'Nuevo usuario' : 'Editar usuario' }}
                </h3>
                <button type="button" class="text-slate-300 hover:text-white" @click="showModal = false">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <form class="space-y-3 p-5 text-xs text-slate-900" @submit.prevent="save">
                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Nombre</span>
                    <input v-model="form.name" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]" required />
                </label>
                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Correo</span>
                    <input v-model="form.email" type="email" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]" required />
                </label>

                <div class="grid grid-cols-2 gap-2.5">
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Rol</span>
                        <select v-model="form.role" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]">
                            <option value="coordinador">Coordinador</option>
                            <option value="admin">Administrador</option>
                        </select>
                    </label>
                    <label class="flex items-end gap-2 pb-2 text-[11px] font-bold text-slate-700">
                        <input v-model="form.active" type="checkbox" class="accent-[#3B1868]" />
                        Usuario activo
                    </label>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">
                            Contraseña {{ editingUser === null ? '' : '(opcional)' }}
                        </span>
                        <input v-model="form.password" type="password" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]" :required="editingUser === null" />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Confirmar contraseña</span>
                        <input v-model="form.password_confirmation" type="password" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]" :required="editingUser === null" />
                    </label>
                </div>

                <div>
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Carreras asignadas</span>
                    <div class="grid max-h-44 grid-cols-1 gap-1 overflow-y-auto rounded-lg border border-slate-200 p-2 sm:grid-cols-2">
                        <label
                            v-for="career in props.careers"
                            :key="career.id"
                            class="flex cursor-pointer items-start gap-1.5 rounded-md px-1 py-0.5 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <input
                                type="checkbox"
                                class="mt-0.5 accent-[#3B1868]"
                                :checked="form.careers.includes(career.id)"
                                @change="toggleCareer(career.id)"
                            />
                            {{ career.name }}
                        </label>
                    </div>
                </div>

                <InputError :message="firstError" />

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 font-bold text-slate-600" @click="showModal = false">
                        Cancelar
                    </button>
                    <button type="submit" class="rounded-lg bg-[#3B1868] px-4 py-1.5 font-extrabold text-white disabled:opacity-60" :disabled="saving">
                        {{ saving ? 'Guardando...' : 'Guardar usuario' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
