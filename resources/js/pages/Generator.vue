<script setup lang="ts">
import type { FormDataConvertible } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    Check,
    Download,
    FileSpreadsheet,
    ImagePlus,
    Layers,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Settings2,
    Trash2,
    Upload,
    UserRound,
    X,
} from '@lucide/vue';
import { toPng } from 'html-to-image';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PosterCanvas from '@/components/generator/PosterCanvas.vue';
import InputError from '@/components/InputError.vue';
import type {
    CharacterTransform,
    GeneratorConfig,
    GeneratorProps,
    ModuleForm,
    ModuleRecord,
} from '@/types/generator';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Generador',
                href: '/generator',
            },
        ],
    },
});

const props = defineProps<GeneratorProps>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);

const MONTH_ORDER = [
    'NOVIEMBRE',
    'DICIEMBRE',
    'ENERO',
    'FEBRERO',
    'MARZO',
    'ABRIL',
    'MAYO',
    'JUNIO',
    'JULIO',
    'AGOSTO',
    'SEPTIEMBRE',
    'OCTUBRE',
];

const LEVELS = [
    'PRIMER NIVEL',
    'SEGUNDO NIVEL',
    'TERCER NIVEL',
    'CUARTO NIVEL',
];

const tabs = [
    { id: 'modules', label: 'Módulos', icon: Layers },
    { id: 'design', label: 'Diseño', icon: Settings2 },
    { id: 'excel', label: 'Excel', icon: FileSpreadsheet },
] as const;

const config = reactive<GeneratorConfig>({ ...props.settings.config });
const logoSize = ref(props.settings.logo_size_px);
const characterVisible = ref(props.settings.character_visible);
const scheduleVisible = ref(props.settings.schedule_visible);
const characterGeneric = reactive<CharacterTransform>({
    ...props.settings.character_generic,
});
const characterIndividual = reactive<CharacterTransform>({
    ...props.settings.character_individual,
});

const activeTab = ref<'modules' | 'design' | 'excel'>('modules');
const moduleSearch = ref('');
const showModal = ref(false);
const editingModule = ref<ModuleRecord | null>(null);
const savingModule = ref(false);
const exporting = ref(false);
const importing = ref(false);
const resetting = ref(false);
const zoom = ref(82);
const posterRef = ref<HTMLElement | null>(null);
const posterWidth = ref(820);
const posterHeight = ref(1020);
const logoInput = ref<HTMLInputElement | null>(null);
const characterInput = ref<HTMLInputElement | null>(null);
const excelInput = ref<HTMLInputElement | null>(null);
let resizeObserver: ResizeObserver | null = null;
let settingsTimer: ReturnType<typeof setTimeout> | null = null;

const form = reactive<ModuleForm>({
    career_id: null,
    nivel: 'PRIMER NIVEL',
    modulo: '',
    asignatura: '',
    docente: '',
    inicio_lunes_iso: '',
    fin_iso: '',
    fin_texto: '',
    horario: '20:00 a 22:00 horas',
    clases_text: '',
    eventos_text: '',
    habilitado: true,
});

const logoUrl = computed(
    () => props.settings.logo_url ?? props.defaults.logo_url,
);
const characterUrl = computed(
    () => props.settings.character_url ?? props.defaults.character_url,
);
const character = computed<CharacterTransform>(() =>
    config.mode === 'individual' ? characterIndividual : characterGeneric,
);

const availableMonths = computed(() => {
    const months = new Set(props.modules.map((module) => module.mes));

    return MONTH_ORDER.filter((month) => months.has(month)).concat(
        Array.from(months).filter((month) => !MONTH_ORDER.includes(month)),
    );
});

const activeMonthModules = computed(() =>
    props.modules.filter((module) => module.mes === config.activeMonth),
);

const enabledMonthModules = computed(() =>
    activeMonthModules.value.filter((module) => module.habilitado),
);

const filteredModules = computed(() => {
    const term = moduleSearch.value.trim().toLowerCase();

    if (term === '') {
        return activeMonthModules.value;
    }

    return activeMonthModules.value.filter((module) =>
        [
            module.asignatura,
            module.docente,
            module.nivel,
            module.career_name ?? '',
        ]
            .join(' ')
            .toLowerCase()
            .includes(term),
    );
});

const selectedModule = computed<ModuleRecord | null>(() => {
    return (
        enabledMonthModules.value.find(
            (module) => module.id === config.selectedModuleId,
        ) ??
        enabledMonthModules.value[0] ??
        null
    );
});

const previewLabel = computed(() => {
    if (config.mode === 'individual' && selectedModule.value !== null) {
        return `Individual: ${selectedModule.value.career_name ?? ''} — ${selectedModule.value.nivel}`;
    }

    return `Genérico: ${config.activeMonth} (${enabledMonthModules.value.length} módulos habilitados)`;
});

const posterBaseWidth = computed(() =>
    config.mode === 'individual' ? 840 : 820,
);

const scaledBoxStyle = computed(() => ({
    width: `${Math.round((posterBaseWidth.value * zoom.value) / 100)}px`,
    height: `${Math.round((posterHeight.value * zoom.value) / 100)}px`,
}));

const posterTransformStyle = computed(() => ({
    transform: `scale(${zoom.value / 100})`,
    transformOrigin: 'top left',
}));

function updatePosterSize(): void {
    if (posterRef.value === null) {
        return;
    }

    posterWidth.value = posterRef.value.offsetWidth;
    posterHeight.value = posterRef.value.offsetHeight;
}

function queueConfig(): void {
    if (settingsTimer !== null) {
        clearTimeout(settingsTimer);
    }

    settingsTimer = setTimeout(() => {
        router.post(
            '/generator/settings',
            { config: { ...config } },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['settings'],
            },
        );
    }, 450);
}

function saveSettings(payload: Record<string, FormDataConvertible>): void {
    router.post('/generator/settings', payload, {
        preserveScroll: true,
        preserveState: true,
        only: ['settings'],
    });
}

function updateConfig(patch: Partial<GeneratorConfig>): void {
    Object.assign(config, patch);
    queueConfig();
}

function changeMonth(): void {
    config.month = config.activeMonth;
    ensureSelectedModule();
    queueConfig();
}

function ensureSelectedModule(): void {
    if (
        !enabledMonthModules.value.some(
            (module) => module.id === config.selectedModuleId,
        )
    ) {
        config.selectedModuleId = enabledMonthModules.value[0]?.id ?? null;
    }
}

function toggleModule(module: ModuleRecord): void {
    router.patch(
        `/generator/modules/${module.id}/toggle`,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            only: ['modules'],
        },
    );
}

function selectForIndividual(module: ModuleRecord): void {
    config.selectedModuleId = module.id;
    config.mode = 'individual';
    queueConfig();
}

function onLogoChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (file === undefined) {
        return;
    }

    router.post(
        '/generator/logo',
        { logo: file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            only: ['settings'],
            onFinish: () => {
                input.value = '';
            },
        },
    );
}

function onCharacterChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (file === undefined) {
        return;
    }

    router.post(
        '/generator/character',
        { character: file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            only: ['settings'],
            onFinish: () => {
                input.value = '';
            },
        },
    );
}

function resetLogo(): void {
    router.delete('/generator/logo', {
        preserveScroll: true,
        preserveState: true,
        only: ['settings'],
    });
}

function resetCharacter(): void {
    router.delete('/generator/character', {
        preserveScroll: true,
        preserveState: true,
        only: ['settings'],
    });
}

function saveLogoSize(): void {
    saveSettings({ logo_size_px: logoSize.value });
}

function saveCharacterTransform(mode: 'generic' | 'individual'): void {
    const transform =
        mode === 'generic' ? characterGeneric : characterIndividual;

    saveSettings({
        [mode === 'generic'
            ? 'character_generic'
            : 'character_individual']: { ...transform },
    });
}

function onImport(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (file === undefined) {
        return;
    }

    importing.value = true;

    router.post(
        '/generator/import',
        { file },
        {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                toast.success('Planificación importada correctamente.');
                activeTab.value = 'modules';
            },
            onError: () => {
                toast.error('No se pudo importar la planificación.');
            },
            onFinish: () => {
                importing.value = false;
                input.value = '';
            },
        },
    );
}

function onResetCatalog(): void {
    if (
        !window.confirm(
            'Se restaurarán los módulos desde la plantilla base. ¿Deseas continuar?',
        )
    ) {
        return;
    }

    resetting.value = true;

    router.post(
        '/generator/reset',
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                toast.success('Catálogo restaurado.');
                activeTab.value = 'modules';
            },
            onError: () => {
                toast.error('No se pudo restaurar el catálogo.');
            },
            onFinish: () => {
                resetting.value = false;
            },
        },
    );
}

function openCreate(): void {
    editingModule.value = null;
    Object.assign(form, {
        career_id: props.careers[0]?.id ?? null,
        nivel: 'PRIMER NIVEL',
        modulo: '',
        asignatura: '',
        docente: '',
        inicio_lunes_iso: new Date().toISOString().slice(0, 10),
        fin_iso: '',
        fin_texto: '',
        horario: '20:00 a 22:00 horas',
        clases_text: '',
        eventos_text: '',
        habilitado: true,
    });
    showModal.value = true;
}

function openEdit(module: ModuleRecord): void {
    editingModule.value = module;
    Object.assign(form, {
        career_id: module.career_id,
        nivel: module.nivel,
        modulo: module.modulo ?? '',
        asignatura: module.asignatura,
        docente: module.docente,
        inicio_lunes_iso: module.inicio_lunes_iso,
        fin_iso: module.fin_iso ?? '',
        fin_texto: module.fin_texto ?? '',
        horario: module.horario,
        clases_text: module.clases.join('\n'),
        eventos_text: module.cronograma_eventos
            .map(
                (event) =>
                    `${event.date} | ${event.label} | ${event.color ?? 'azul'}`,
            )
            .join('\n'),
        habilitado: module.habilitado,
    });
    showModal.value = true;
}

function parseEventLines(): ModuleRecord['cronograma_eventos'] {
    return form.eventos_text
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '')
        .map((line) => {
            const [date = '', label = '', color = 'azul'] = line
                .split('|')
                .map((part) => part.trim());

            return { date, label, color };
        })
        .filter((event) => event.date !== '' && event.label !== '');
}

function saveModule(): void {
    const payload = {
        career_id: form.career_id,
        nivel: form.nivel,
        modulo: form.modulo.trim() === '' ? null : form.modulo.trim(),
        asignatura: form.asignatura.trim(),
        docente: form.docente.trim(),
        inicio_lunes_iso: form.inicio_lunes_iso,
        fin_iso: form.fin_iso === '' ? null : form.fin_iso,
        fin_texto: form.fin_texto.trim() === '' ? null : form.fin_texto.trim(),
        horario: form.horario.trim() === '' ? '20:00 a 22:00 horas' : form.horario.trim(),
        clases: form.clases_text
            .split(/\n|,/)
            .map((date) => date.trim())
            .filter((date) => date !== ''),
        cronograma_eventos: parseEventLines(),
        habilitado: form.habilitado,
    };

    savingModule.value = true;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            toast.success(
                editingModule.value === null
                    ? 'Módulo creado.'
                    : 'Módulo actualizado.',
            );
        },
        onError: () => {
            toast.error('Revisa los campos del módulo.');
        },
        onFinish: () => {
            savingModule.value = false;
        },
    };

    if (editingModule.value === null) {
        router.post('/generator/modules', payload, options);
    } else {
        router.put(
            `/generator/modules/${editingModule.value.id}`,
            payload,
            options,
        );
    }
}

function deleteModule(module: ModuleRecord): void {
    if (
        !window.confirm(
            `¿Eliminar el módulo "${module.asignatura}"? Esta acción no se puede deshacer.`,
        )
    ) {
        return;
    }

    router.delete(`/generator/modules/${module.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success('Módulo eliminado.'),
    });
}

async function exportPng(): Promise<void> {
    if (posterRef.value === null || exporting.value) {
        return;
    }

    exporting.value = true;

    try {
        await document.fonts.ready;

        const dataUrl = await toPng(posterRef.value, {
            cacheBust: true,
            pixelRatio: 2,
            backgroundColor: '#ffffff',
            width: posterWidth.value,
            height: posterHeight.value,
        });

        const link = document.createElement('a');
        link.download = `comunicado-${config.activeMonth.toLowerCase()}-${config.mode}.png`;
        link.href = dataUrl;
        link.click();
        toast.success('Afiche descargado.');
    } catch {
        toast.error('No se pudo generar la imagen del afiche.');
    } finally {
        exporting.value = false;
    }
}

function careerName(module: ModuleRecord): string {
    return module.career_name ?? 'Sin carrera';
}

watch(
    () => props.modules,
    () => {
        if (availableMonths.value.length > 0 && !availableMonths.value.includes(config.activeMonth)) {
            config.activeMonth = availableMonths.value[0];
            config.month = availableMonths.value[0];
        }

        ensureSelectedModule();
        void nextTick(updatePosterSize);
    },
);

onMounted(() => {
    if (
        availableMonths.value.length > 0 &&
        !availableMonths.value.includes(config.activeMonth)
    ) {
        config.activeMonth = availableMonths.value[0];
        config.month = availableMonths.value[0];
    }

    ensureSelectedModule();
    updatePosterSize();

    if (posterRef.value !== null) {
        resizeObserver = new ResizeObserver(updatePosterSize);
        resizeObserver.observe(posterRef.value);
    }
});

onBeforeUnmount(() => {
    if (settingsTimer !== null) {
        clearTimeout(settingsTimer);
    }

    resizeObserver?.disconnect();
});
</script>

<template>
    <Head title="Generador de comunicados" />

    <div class="flex min-h-[calc(100vh-4rem)] flex-col gap-4 bg-[#eceff5] p-4 lg:h-[calc(100vh-4rem)] lg:flex-row lg:overflow-hidden">
        <aside class="flex w-full shrink-0 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm lg:w-[390px]">
            <div class="border-b-4 border-[#E5A91A] bg-[#2A0E4F] px-4 py-3 text-white">
                <div class="font-display text-sm font-extrabold tracking-wide uppercase">
                    Generador de comunicados
                </div>
                <div class="mt-0.5 text-[11px] font-medium text-slate-300">
                    Instituto Superior Universitario Japón
                </div>
            </div>

            <div class="grid grid-cols-3 gap-1 border-b border-slate-200 bg-slate-50 p-2">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-2 text-[11px] font-bold transition"
                    :class="
                        activeTab === tab.id
                            ? 'bg-[#3B1868] text-white shadow'
                            : 'text-slate-600 hover:bg-white'
                    "
                    @click="activeTab = tab.id"
                >
                    <component :is="tab.icon" class="h-3.5 w-3.5" />
                    {{ tab.label }}
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-4">
                <template v-if="activeTab === 'modules'">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Módulos del mes</div>
                            <div class="text-[11px] text-slate-500">
                                {{ enabledMonthModules.length }} habilitados de {{ activeMonthModules.length }}
                            </div>
                        </div>
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-lg bg-[#E5A91A] px-2.5 py-1.5 text-[11px] font-extrabold text-[#2A0E4F] transition hover:bg-[#F3BA2F]"
                            @click="openCreate"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            Nuevo
                        </button>
                    </div>

                    <div class="mb-3 grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="mb-1 block text-[10px] font-bold tracking-wide text-slate-500 uppercase">Mes activo</span>
                            <select
                                v-model="config.activeMonth"
                                class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700 outline-none focus:border-[#4C2282]"
                                @change="changeMonth"
                            >
                                <option v-for="month in availableMonths" :key="month" :value="month">
                                    {{ month }}
                                </option>
                                <option v-if="availableMonths.length === 0" value="">Sin módulos</option>
                            </select>
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-[10px] font-bold tracking-wide text-slate-500 uppercase">Nivel</span>
                            <select
                                v-model="config.genericLevelFilter"
                                class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-semibold text-slate-700 outline-none focus:border-[#4C2282]"
                                @change="updateConfig({ genericLevelFilter: config.genericLevelFilter })"
                            >
                                <option value="ALL">Todos</option>
                                <option v-for="level in LEVELS" :key="level" :value="level">{{ level }}</option>
                            </select>
                        </label>
                    </div>

                    <div class="mb-3 flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <CalendarDays class="h-4 w-4 text-[#4C2282]" />
                        <div class="flex-1">
                            <div class="text-[10px] font-bold tracking-wide text-slate-500 uppercase">Modo de afiche</div>
                            <div class="text-xs font-extrabold text-[#2A0E4F]">
                                {{ config.mode === 'generic' ? 'Genérico consolidado' : 'Individual' }}
                            </div>
                        </div>
                        <select
                            v-model="config.mode"
                            class="rounded-lg border border-slate-300 bg-white px-2 py-1 text-[11px] font-bold text-slate-700"
                            @change="updateConfig({ mode: config.mode })"
                        >
                            <option value="generic">Genérico</option>
                            <option value="individual">Individual</option>
                        </select>
                    </div>

                    <div class="relative mb-3">
                        <Search class="pointer-events-none absolute top-2 left-2.5 h-3.5 w-3.5 text-slate-400" />
                        <input
                            v-model="moduleSearch"
                            type="search"
                            placeholder="Buscar asignatura, docente..."
                            class="w-full rounded-lg border border-slate-300 bg-white py-1.5 pr-2 pl-8 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                        />
                    </div>

                    <div class="space-y-2">
                        <div
                            v-for="module in filteredModules"
                            :key="module.id"
                            class="rounded-xl border bg-white p-2.5 transition"
                            :class="
                                config.selectedModuleId === module.id
                                    ? 'border-[#E5A91A] shadow-sm ring-1 ring-[#E5A91A]/40'
                                    : 'border-slate-200 hover:border-purple-300'
                            "
                        >
                            <div class="flex items-start gap-2">
                                <button
                                    type="button"
                                    class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border transition"
                                    :class="
                                        module.habilitado
                                            ? 'border-[#3B1868] bg-[#3B1868] text-white'
                                            : 'border-slate-300 bg-white text-transparent'
                                    "
                                    :title="module.habilitado ? 'Ocultar del afiche' : 'Mostrar en el afiche'"
                                    @click="toggleModule(module)"
                                >
                                    <Check class="h-3.5 w-3.5" />
                                </button>

                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-[10px] font-bold tracking-wide text-[#4C2282] uppercase">
                                        {{ careerName(module) }}
                                    </div>
                                    <div class="mt-0.5 text-xs leading-snug font-extrabold text-slate-800">
                                        {{ module.asignatura }}
                                    </div>
                                    <div class="mt-0.5 text-[10.5px] text-slate-500">
                                        {{ module.nivel }}<span v-if="module.modulo"> · Mód. {{ module.modulo }}</span>
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1 text-[10.5px] text-slate-500">
                                        <UserRound class="h-3 w-3" />
                                        <span class="truncate">{{ module.docente }}</span>
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col gap-1">
                                    <button
                                        type="button"
                                        class="rounded-md border border-slate-200 p-1 text-slate-500 transition hover:border-[#4C2282] hover:text-[#4C2282]"
                                        title="Editar módulo"
                                        @click="openEdit(module)"
                                    >
                                        <Pencil class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md border border-slate-200 p-1 text-slate-500 transition hover:border-red-300 hover:text-red-600"
                                        title="Eliminar módulo"
                                        @click="deleteModule(module)"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div class="mt-2 flex items-center justify-between gap-2 border-t border-slate-100 pt-1.5">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[9.5px] font-extrabold uppercase"
                                    :class="
                                        module.habilitado
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-slate-100 text-slate-500'
                                    "
                                >
                                    {{ module.habilitado ? 'Habilitado' : 'Oculto' }}
                                </span>
                                <button
                                    type="button"
                                    class="rounded-md bg-[#F8F6FB] px-2 py-1 text-[10px] font-bold text-[#4C2282] transition hover:bg-purple-100"
                                    @click="selectForIndividual(module)"
                                >
                                    Ver individual
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="filteredModules.length === 0"
                            class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-xs text-slate-500"
                        >
                            No hay módulos para {{ config.activeMonth }}.
                        </div>
                    </div>
                </template>

                <template v-else-if="activeTab === 'design'">
                    <div class="space-y-4">
                        <div>
                            <div class="mb-2 text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Textos del afiche</div>
                            <label class="mb-2 block">
                                <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Título principal</span>
                                <input
                                    v-model="config.title"
                                    type="text"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                                    @input="queueConfig"
                                />
                            </label>
                            <label class="mb-2 block">
                                <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Subtítulo</span>
                                <input
                                    v-model="config.subtitle"
                                    type="text"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                                    @input="queueConfig"
                                />
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="block">
                                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Periodo</span>
                                    <input
                                        v-model="config.period"
                                        type="text"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                                        @input="queueConfig"
                                    />
                                </label>
                                <label class="block">
                                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Mes visible</span>
                                    <input
                                        v-model="config.month"
                                        type="text"
                                        class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                                        @input="queueConfig"
                                    />
                                </label>
                            </div>
                            <label class="mt-2 block">
                                <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Insignia de módulos ocultos</span>
                                <input
                                    v-model="config.disabledBadge"
                                    type="text"
                                    class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]"
                                    @input="queueConfig"
                                />
                            </label>
                        </div>

                        <div class="border-t border-slate-200 pt-3">
                            <div class="mb-2 flex items-center justify-between">
                                <div class="text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Logo institucional</div>
                                <button
                                    type="button"
                                    class="text-[10px] font-bold text-[#4C2282] underline"
                                    @click="resetLogo"
                                >
                                    Restaurar
                                </button>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px] font-bold text-slate-700"
                                    @click="logoInput?.click()"
                                >
                                    <ImagePlus class="h-3.5 w-3.5" />
                                    Subir logo
                                </button>
                                <input
                                    ref="logoInput"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                    class="hidden"
                                    @change="onLogoChange"
                                />
                                <div class="flex flex-1 items-center gap-2">
                                    <input
                                        v-model.number="logoSize"
                                        type="range"
                                        min="28"
                                        max="110"
                                        class="w-full"
                                        @change="saveLogoSize"
                                    />
                                    <span class="w-9 text-right text-[10px] font-bold text-slate-600">{{ logoSize }}px</span>
                                </div>
                            </div>
                            <InputError class="mt-1" :message="errors.logo" />
                        </div>

                        <div class="border-t border-slate-200 pt-3">
                            <div class="mb-2 flex items-center justify-between">
                                <div class="text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Personaje institucional</div>
                                <button
                                    type="button"
                                    class="text-[10px] font-bold text-[#4C2282] underline"
                                    @click="resetCharacter"
                                >
                                    Restaurar
                                </button>
                            </div>

                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px] font-bold text-slate-700"
                                    @click="characterInput?.click()"
                                >
                                    <ImagePlus class="h-3.5 w-3.5" />
                                    Subir personaje
                                </button>
                                <input
                                    ref="characterInput"
                                    type="file"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="hidden"
                                    @change="onCharacterChange"
                                />
                                <label class="ml-auto flex items-center gap-1.5 text-[11px] font-bold text-slate-600">
                                    <input
                                        v-model="characterVisible"
                                        type="checkbox"
                                        class="accent-[#3B1868]"
                                        @change="saveSettings({ character_visible: characterVisible })"
                                    />
                                    Visible
                                </label>
                            </div>
                            <InputError class="mt-1" :message="errors.character" />

                            <div class="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                                <div class="mb-1 text-[10px] font-bold tracking-wide text-slate-500 uppercase">
                                    Ajuste en modo {{ config.mode === 'generic' ? 'genérico' : 'individual' }}
                                </div>
                                <label class="mb-1 flex items-center gap-2 text-[10px] font-bold text-slate-600">
                                    <span class="w-10">Tamaño</span>
                                    <input
                                        v-if="config.mode === 'generic'"
                                        v-model.number="characterGeneric.scale"
                                        type="range"
                                        min="50"
                                        max="180"
                                        class="flex-1"
                                        @change="saveCharacterTransform('generic')"
                                    />
                                    <input
                                        v-else
                                        v-model.number="characterIndividual.scale"
                                        type="range"
                                        min="50"
                                        max="180"
                                        class="flex-1"
                                        @change="saveCharacterTransform('individual')"
                                    />
                                </label>
                                <label class="mb-1 flex items-center gap-2 text-[10px] font-bold text-slate-600">
                                    <span class="w-10">Horiz.</span>
                                    <input
                                        v-if="config.mode === 'generic'"
                                        v-model.number="characterGeneric.x"
                                        type="range"
                                        min="-120"
                                        max="120"
                                        class="flex-1"
                                        @change="saveCharacterTransform('generic')"
                                    />
                                    <input
                                        v-else
                                        v-model.number="characterIndividual.x"
                                        type="range"
                                        min="-120"
                                        max="120"
                                        class="flex-1"
                                        @change="saveCharacterTransform('individual')"
                                    />
                                </label>
                                <label class="flex items-center gap-2 text-[10px] font-bold text-slate-600">
                                    <span class="w-10">Vert.</span>
                                    <input
                                        v-if="config.mode === 'generic'"
                                        v-model.number="characterGeneric.y"
                                        type="range"
                                        min="-120"
                                        max="120"
                                        class="flex-1"
                                        @change="saveCharacterTransform('generic')"
                                    />
                                    <input
                                        v-else
                                        v-model.number="characterIndividual.y"
                                        type="range"
                                        min="-120"
                                        max="120"
                                        class="flex-1"
                                        @change="saveCharacterTransform('individual')"
                                    />
                                </label>
                            </div>
                        </div>

                        <div class="border-t border-slate-200 pt-3">
                            <label class="flex items-center justify-between gap-3 text-[11px] font-bold text-slate-700">
                                Mostrar cronograma en modo individual
                                <input
                                    v-model="scheduleVisible"
                                    type="checkbox"
                                    class="accent-[#3B1868]"
                                    @change="saveSettings({ schedule_visible: scheduleVisible })"
                                />
                            </label>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div class="space-y-4">
                        <div class="rounded-xl border border-purple-100 bg-[#F8F6FB] p-3">
                            <div class="text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Importar planificación</div>
                            <p class="mt-1 text-[11px] leading-relaxed text-slate-600">
                                Sube el archivo Excel institucional. Se actualizarán los módulos de
                                {{ props.isAdmin ? 'todas las carreras' : 'tus carreras asignadas' }}.
                            </p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="flex items-center gap-1.5 rounded-lg bg-[#3B1868] px-3 py-2 text-[11px] font-extrabold text-white transition hover:bg-[#4C2282] disabled:opacity-60"
                                    :disabled="importing"
                                    @click="excelInput?.click()"
                                >
                                    <Upload class="h-3.5 w-3.5" />
                                    {{ importing ? 'Importando...' : 'Seleccionar Excel' }}
                                </button>
                                <input
                                    ref="excelInput"
                                    type="file"
                                    accept=".xlsx,.xls"
                                    class="hidden"
                                    @change="onImport"
                                />
                                <button
                                    type="button"
                                    class="flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-[11px] font-extrabold text-slate-700 transition hover:border-[#4C2282] disabled:opacity-60"
                                    :disabled="resetting"
                                    @click="onResetCatalog"
                                >
                                    <RefreshCw class="h-3.5 w-3.5" />
                                    {{ resetting ? 'Restaurando...' : 'Restaurar catálogo' }}
                                </button>
                            </div>
                            <InputError class="mt-2" :message="errors.file" />
                        </div>

                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="text-xs font-extrabold tracking-wide text-[#2A0E4F] uppercase">Resumen del catálogo</div>
                            <dl class="mt-2 grid grid-cols-2 gap-2 text-[11px]">
                                <div class="rounded-lg bg-slate-50 p-2">
                                    <dt class="font-bold text-slate-500 uppercase">Módulos</dt>
                                    <dd class="text-lg font-black text-[#2A0E4F]">{{ props.modules.length }}</dd>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-2">
                                    <dt class="font-bold text-slate-500 uppercase">Habilitados</dt>
                                    <dd class="text-lg font-black text-[#2A0E4F]">
                                        {{ props.modules.filter((module) => module.habilitado).length }}
                                    </dd>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-2">
                                    <dt class="font-bold text-slate-500 uppercase">Carreras</dt>
                                    <dd class="text-lg font-black text-[#2A0E4F]">{{ props.careers.length }}</dd>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-2">
                                    <dt class="font-bold text-slate-500 uppercase">Mes activo</dt>
                                    <dd class="text-sm font-black text-[#2A0E4F]">{{ config.activeMonth }}</dd>
                                </div>
                            </dl>
                        </div>

                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-[11px] leading-relaxed text-amber-900">
                            <strong>Consejo:</strong> después de importar, revisa la pestaña Módulos
                            para habilitar solo las asignaturas que deseas publicar y ajustar el mes activo.
                        </div>
                    </div>
                </template>
            </div>
        </aside>

        <section class="flex min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-2.5">
                <div class="min-w-0 flex-1">
                    <div class="truncate text-[11px] font-extrabold text-[#2A0E4F]">
                        {{ previewLabel }}
                    </div>
                    <div class="text-[10px] text-slate-500">
                        Vista previa del afiche · 820 px de ancho
                    </div>
                </div>

                <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-100 px-2.5 py-1">
                    <button
                        type="button"
                        class="rounded-lg bg-[#3B1868] px-2 py-0.5 text-[10.5px] font-extrabold text-white"
                        @click="zoom = 82"
                    >
                        Ajustar
                    </button>
                    <input v-model.number="zoom" type="range" min="30" max="110" class="w-24" />
                    <span class="w-9 text-right text-[11px] font-bold text-[#3B1868]">{{ zoom }}%</span>
                </div>

                <button
                    type="button"
                    class="flex items-center gap-1.5 rounded-lg bg-[#E5A91A] px-3 py-1.5 text-[11px] font-extrabold text-[#2A0E4F] transition hover:bg-[#F3BA2F] disabled:opacity-60"
                    :disabled="exporting"
                    @click="exportPng"
                >
                    <Download class="h-3.5 w-3.5" />
                    {{ exporting ? 'Generando...' : 'Descargar PNG' }}
                </button>
            </div>

            <div class="flex flex-1 items-start justify-center overflow-auto bg-[#e3e7ef] p-4 sm:p-6">
                <div :style="scaledBoxStyle" class="shrink-0">
                    <div :style="posterTransformStyle">
                        <div
                            ref="posterRef"
                            :style="{ width: `${posterBaseWidth}px` }"
                        >
                            <PosterCanvas
                                :modules="props.modules"
                                :config="config"
                                :logo-url="logoUrl"
                                :character-url="characterUrl"
                                :logo-size="logoSize"
                                :character-visible="characterVisible"
                                :schedule-visible="scheduleVisible"
                                :character="character"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-3 backdrop-blur-sm sm:p-4"
        @click.self="showModal = false"
    >
        <div class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="sticky top-0 z-10 flex items-center justify-between border-b-4 border-[#E5A91A] bg-[#2A0E4F] px-5 py-3.5 text-white">
                <h3 class="font-display text-sm font-bold tracking-wider uppercase">
                    {{ editingModule === null ? 'Nuevo módulo' : 'Editar módulo' }}
                </h3>
                <button type="button" class="text-lg font-bold text-slate-300 hover:text-white" @click="showModal = false">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <form class="space-y-3 p-5 text-xs text-slate-900" @submit.prevent="saveModule">
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Carrera</span>
                        <select v-model="form.career_id" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 outline-none focus:border-[#4C2282]" required>
                            <option :value="null" disabled>Selecciona una carrera</option>
                            <option v-for="career in props.careers" :key="career.id" :value="career.id">
                                {{ career.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Módulo</span>
                        <input v-model="form.modulo" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" placeholder="1, 2, TRANSVERSAL" />
                    </label>
                </div>

                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Nivel</span>
                        <select v-model="form.nivel" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 outline-none focus:border-[#4C2282]" required>
                            <option v-for="level in LEVELS" :key="level" :value="level">{{ level }}</option>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Horario</span>
                        <input v-model="form.horario" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" />
                    </label>
                </div>

                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Asignatura</span>
                    <input v-model="form.asignatura" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" required />
                </label>

                <label class="block">
                    <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Docente</span>
                    <input v-model="form.docente" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" required />
                </label>

                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Inicio (lunes)</span>
                        <input v-model="form.inicio_lunes_iso" type="date" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 outline-none focus:border-[#4C2282]" required />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Fin (fecha)</span>
                        <input v-model="form.fin_iso" type="date" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 outline-none focus:border-[#4C2282]" />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Texto de cierre</span>
                        <input v-model="form.fin_texto" type="text" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" placeholder="Consultar Aula Virtual" />
                    </label>
                </div>

                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Clases síncronas (una fecha ISO por línea)</span>
                        <textarea v-model="form.clases_text" rows="4" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 font-mono text-[11px] text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" placeholder="2026-12-01&#10;2026-12-02" />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-[10px] font-bold text-slate-500 uppercase">Eventos: fecha | texto | color</span>
                        <textarea v-model="form.eventos_text" rows="4" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 font-mono text-[11px] text-slate-900 placeholder:text-slate-400 outline-none focus:border-[#4C2282]" placeholder="2026-12-03 | FERIADO | dorado" />
                    </label>
                </div>

                <label class="flex items-center gap-2 text-[11px] font-bold text-slate-700">
                    <input v-model="form.habilitado" type="checkbox" class="accent-[#3B1868]" />
                    Mostrar este módulo en el afiche
                </label>

                <div v-if="Object.keys(errors).length > 0" class="rounded-lg border border-red-200 bg-red-50 p-2 text-[11px] font-semibold text-red-700">
                    {{ Object.values(errors)[0] }}
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-200 pt-3">
                    <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 text-[11px] font-bold text-slate-600" @click="showModal = false">
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-[#3B1868] px-4 py-1.5 text-[11px] font-extrabold text-white disabled:opacity-60"
                        :disabled="savingModule"
                    >
                        {{ savingModule ? 'Guardando...' : 'Guardar módulo' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
