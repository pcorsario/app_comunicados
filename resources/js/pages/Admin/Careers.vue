<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { GraduationCap, Pencil, Plus, Trash2, X } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Carreras', href: '/admin/careers' },
        ],
    },
});

type CareerRecord = {
    id: number;
    name: string;
    short_name: string | null;
    sort_order: number;
    modules_count: number;
    users_count: number;
};

const page = usePage();
const firstError = computed(() => Object.values((page.props.errors ?? {}) as Record<string, string>)[0] ?? '');

const props = defineProps<{ careers: CareerRecord[] }>();

const showModal = ref(false);
const editingCareer = ref<CareerRecord | null>(null);
const saving = ref(false);
const form = reactive({ name: '', short_name: '' });

function openCreate(): void {
    editingCareer.value = null;
    form.name = '';
    form.short_name = '';
    showModal.value = true;
}

function openEdit(career: CareerRecord): void {
    editingCareer.value = career;
    form.name = career.name;
    form.short_name = career.short_name ?? '';
    showModal.value = true;
}

function save(): void {
    saving.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            toast.success(
                editingCareer.value === null
                    ? 'Carrera creada.'
                    : 'Carrera actualizada.',
            );
        },
        onError: () => toast.error('Revisa los datos de la carrera.'),
        onFinish: () => {
            saving.value = false;
        },
    };

    if (editingCareer.value === null) {
        router.post('/admin/careers', { ...form }, options);
    } else {
        router.put(`/admin/careers/${editingCareer.value.id}`, { ...form }, options);
    }
}

function destroy(career: CareerRecord): void {
    if (
        !window.confirm(
            `¿Eliminar la carrera "${career.name}"? También se eliminarán sus módulos.`,
        )
    ) {
        return;
    }

    router.delete(`/admin/careers/${career.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success('Carrera eliminada.'),
    });
}
</script>

<template>
    <Head title="Carreras" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-[#2A0E4F]">Carreras</h1>
                <p class="text-xs text-slate-500">
                    Catálogo de carreras disponibles para asignar a coordinadores.
                </p>
            </div>
            <button
                type="button"
                class="flex items-center gap-1.5 rounded-lg bg-[#E5A91A] px-3 py-2 text-xs font-extrabold text-[#2A0E4F] transition hover:bg-[#F3BA2F]"
                @click="openCreate"
            >
                <Plus class="h-4 w-4" />
                Nueva carrera
            </button>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="career in props.careers"
                :key="career.id"
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5">
                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#F8F6FB] text-[#4C2282]">
                            <GraduationCap class="h-4 w-4" />
                        </div>
                        <div>
                            <h2 class="text-sm leading-snug font-extrabold text-[#2A0E4F]">
                                {{ career.name }}
                            </h2>
                            <p class="mt-0.5 text-[11px] text-slate-500">
                                {{ career.short_name || 'Sin nombre corto' }}
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 p-1.5 text-slate-500 transition hover:border-[#4C2282] hover:text-[#4C2282]"
                            @click="openEdit(career)"
                        >
                            <Pencil class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-200 p-1.5 text-slate-500 transition hover:border-red-300 hover:text-red-600"
                            @click="destroy(career)"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <div class="mt-3 grid grid-cols-2 gap-2">
                    <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div class="text-[9.5px] font-bold text-slate-500 uppercase">Módulos</div>
                        <div class="text-base font-black text-[#2A0E4F]">{{ career.modules_count }}</div>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                        <div class="text-[9.5px] font-bold text-slate-500 uppercase">Coordinadores</div>
                        <div class="text-base font-black text-[#2A0E4F]">{{ career.users_count }}</div>
                    </div>
                </div>
            </article>

            <div
                v-if="props.careers.length === 0"
                class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 sm:col-span-2 xl:col-span-3"
            >
                Aún no hay carreras registradas.
            </div>
        </div>
    </div>

    <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm"
        @click.self="showModal = false"
    >
        <div class="w-full max-w-md rounded-2xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b-4 border-[#E5A91A] bg-[#2A0E4F] px-5 py-3.5 text-white">
                <h3 class="text-sm font-bold tracking-wider uppercase">
                    {{ editingCareer === null ? 'Nueva carrera' : 'Editar carrera' }}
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
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Nombre corto</span>
                    <input v-model="form.short_name" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-slate-900 outline-none focus:border-[#4C2282]" />
                </label>

                <InputError :message="firstError" />

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 font-bold text-slate-600" @click="showModal = false">
                        Cancelar
                    </button>
                    <button type="submit" class="rounded-lg bg-[#3B1868] px-4 py-1.5 font-extrabold text-white disabled:opacity-60" :disabled="saving">
                        {{ saving ? 'Guardando...' : 'Guardar carrera' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
