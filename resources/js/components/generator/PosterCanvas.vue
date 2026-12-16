<script setup lang="ts">
import { computed } from 'vue';
import type {
    CharacterTransform,
    GeneratorConfig,
    ModuleRecord,
} from '@/types/generator';

const props = defineProps<{
    modules: ModuleRecord[];
    config: GeneratorConfig;
    logoUrl: string;
    characterUrl: string;
    logoSize: number;
    characterVisible: boolean;
    scheduleVisible: boolean;
    character: CharacterTransform;
}>();

const MONTHS_FULL = [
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
    'NOVIEMBRE',
    'DICIEMBRE',
];

const MONTHS_SHORT = [
    'ENE',
    'FEB',
    'MAR',
    'ABR',
    'MAY',
    'JUN',
    'JUL',
    'AGO',
    'SEP',
    'OCT',
    'NOV',
    'DIC',
];

const MONTHS_LOWER = [
    'enero',
    'febrero',
    'marzo',
    'abril',
    'mayo',
    'junio',
    'julio',
    'agosto',
    'septiembre',
    'octubre',
    'noviembre',
    'diciembre',
];

const DAY_NAMES = [
    'Domingo',
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
];

const PERIOD_START = '2026-11-16';
const PERIOD_END = '2027-04-15';

function parseIso(iso: string): Date {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(year, month - 1, day, 12, 0, 0);
}

function toIso(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function addDays(iso: string, days: number): string {
    const date = parseIso(iso);
    date.setDate(date.getDate() + days);

    return toIso(date);
}

function mondayOf(iso: string): string {
    const date = parseIso(iso);
    const offset = (date.getDay() + 6) % 7;
    date.setDate(date.getDate() - offset);

    return toIso(date);
}

function formatLongDate(iso: string): string {
    const date = parseIso(iso);

    return `${DAY_NAMES[date.getDay()]} ${date.getDate()} de ${MONTHS_LOWER[date.getMonth()]} ${date.getFullYear()}`;
}

function formatClassDate(iso: string): string {
    const date = parseIso(iso);

    return `${DAY_NAMES[date.getDay()].slice(0, 3)} ${date.getDate()} ${MONTHS_SHORT[date.getMonth()].toLowerCase()}`;
}

function academicWeek(monday: string): number | null {
    if (monday < PERIOD_START || monday > PERIOD_END) {
        return null;
    }

    const diff = Math.round(
        (parseIso(monday).getTime() - parseIso(PERIOD_START).getTime()) /
            (7 * 24 * 60 * 60 * 1000),
    );

    const adjusted = monday >= '2027-01-04' ? diff - 2 : diff;

    return Math.max(1, adjusted + 1);
}

const activeMonthModules = computed(() => {
    return props.modules.filter(
        (module) =>
            module.mes === props.config.activeMonth && module.habilitado,
    );
});

const genericModules = computed(() => {
    if (props.config.genericLevelFilter === 'ALL') {
        return activeMonthModules.value;
    }

    return activeMonthModules.value.filter(
        (module) => module.nivel === props.config.genericLevelFilter,
    );
});

type GenericGroup = {
    career: string;
    modules: ModuleRecord[];
    disabledCount: number;
};

const groupedModules = computed<GenericGroup[]>(() => {
    const groups = new Map<string, GenericGroup>();

    for (const module of genericModules.value) {
        const career = module.career_name ?? 'SIN CARRERA';
        const group = groups.get(career) ?? {
            career,
            modules: [],
            disabledCount: 0,
        };

        group.modules.push(module);
        groups.set(career, group);
    }

    for (const module of props.modules) {
        if (
            module.mes === props.config.activeMonth &&
            module.habilitado === false
        ) {
            const career = module.career_name ?? 'SIN CARRERA';
            const group = groups.get(career);

            if (group !== undefined) {
                group.disabledCount++;
            }
        }
    }

    return Array.from(groups.values());
});

const selectedModule = computed<ModuleRecord | null>(() => {
    return (
        activeMonthModules.value.find(
            (module) => module.id === props.config.selectedModuleId,
        ) ??
        activeMonthModules.value[0] ??
        null
    );
});

const characterStyle = computed(() => ({
    transform: `translate(${props.character.x}px, ${props.character.y}px) scale(${props.character.scale / 100})`,
    transformOrigin: 'center center',
}));

const characterWidth = computed(() =>
    props.config.mode === 'individual' ? 205 : 185,
);

function gridStyle(count: number): Record<string, string> {
    const columns = count === 1 ? 1 : count === 2 ? 2 : count === 3 ? 3 : 4;

    return {
        gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))`,
        maxWidth: count === 1 ? '360px' : '100%',
    };
}

function isCompact(count: number): boolean {
    return count >= 4;
}

function eventClass(color: string | undefined): string {
    const value = (color ?? '').toLowerCase();

    if (
        value.includes('dorad') ||
        value.includes('gold') ||
        value.includes('amarill')
    ) {
        return 'crono-act-final';
    }

    if (value.includes('morad') || value.includes('purpl')) {
        return 'crono-act-sync';
    }

    return 'crono-act-blue';
}

type CronogramaDay = {
    iso: string;
    number: number;
    monthTag: string | null;
    kind: 'sync' | 'event' | 'final' | 'pao';
    label: string;
    sub: string | null;
    color: string | null;
};

type CronogramaWeek = {
    monday: string;
    number: number;
    days: CronogramaDay[];
};

const cronograma = computed<{ title: string; weeks: CronogramaWeek[] } | null>(
    () => {
        const module = selectedModule.value;

        if (module === null || !props.scheduleVisible) {
            return null;
        }

        const startMonday = mondayOf(module.inicio_lunes_iso);
        const syncMap = new Map<string, { number: number }>();
        const eventMap = new Map<string, { label: string; color: string }>();
        const finals = new Set<string>();

        module.clases.forEach((iso, index) => {
            syncMap.set(iso, { number: index + 1 });
        });

        module.cronograma_eventos.forEach((event) => {
            eventMap.set(event.date, {
                label: event.label,
                color: event.color ?? 'azul',
            });
        });

        if (module.fin_iso !== null) {
            finals.add(module.fin_iso);
        }

        const eventDates = [
            ...syncMap.keys(),
            ...eventMap.keys(),
            ...finals,
        ].sort();

        let endMonday = addDays(startMonday, 21);

        if (eventDates.length > 0) {
            const lastMonday = mondayOf(eventDates[eventDates.length - 1]);

            if (lastMonday > endMonday) {
                endMonday = lastMonday;
            }
        }

        const weeks: CronogramaWeek[] = [];
        let cursor = startMonday;
        let safety = 0;

        while (cursor <= endMonday && safety < 20) {
            const hasEvent = Array.from({ length: 7 }, (_, offset) =>
                addDays(cursor, offset),
            ).some(
                (iso) =>
                    syncMap.has(iso) ||
                    eventMap.has(iso) ||
                    finals.has(iso),
            );

            const isRecess =
                cursor === '2026-12-21' || cursor === '2026-12-28';

            if (!isRecess || hasEvent) {
                weeks.push({
                    monday: cursor,
                    number: academicWeek(cursor) ?? weeks.length + 1,
                    days: [],
                });
            }

            cursor = addDays(cursor, 7);
            safety++;
        }

        let previousMonth = parseIso(startMonday).getMonth();
        let firstDay = true;

        for (const week of weeks) {
            for (let offset = 0; offset < 7; offset++) {
                const iso = addDays(week.monday, offset);
                const date = parseIso(iso);
                const monthChanged =
                    !firstDay && date.getMonth() !== previousMonth;

                firstDay = false;
                previousMonth = date.getMonth();

                let kind: CronogramaDay['kind'] = 'pao';
                let label = 'PAO';
                let sub: string | null = null;
                let color: string | null = null;

                if (syncMap.has(iso)) {
                    kind = 'sync';
                    label = `CLASE SÍNCRONA_${syncMap.get(iso)?.number}`;
                    sub = '2 HORAS';
                } else if (eventMap.has(iso)) {
                    kind = 'event';
                    const event = eventMap.get(iso);
                    label = event?.label ?? '';
                    color = event?.color ?? 'azul';
                } else if (finals.has(iso)) {
                    kind = 'final';
                    label = 'EVALUACIÓN FINAL / CIERRE';
                }

                week.days.push({
                    iso,
                    number: date.getDate(),
                    monthTag: monthChanged
                        ? MONTHS_SHORT[date.getMonth()]
                        : null,
                    kind,
                    label,
                    sub,
                    color,
                });
            }
        }

        const months = new Set<string>();

        for (const week of weeks) {
            for (const day of week.days) {
                months.add(MONTHS_FULL[parseIso(day.iso).getMonth()]);
            }
        }

        const title =
            months.size > 1
                ? `CRONOGRAMA: ${Array.from(months).join(' — ')}`
                : `CRONOGRAMA: ${Array.from(months)[0] ?? module.mes}`;

        return { title, weeks };
    },
);
</script>

<template>
    <div class="poster-canvas" :class="{ 'mode-individual': config.mode === 'individual' }">
        <div class="h-3 bg-gradient-to-r from-[#2A0E4F] via-[#4C2282] to-[#2A0E4F]" />

        <header class="poster-header">
            <div class="flex items-center justify-between gap-4 rounded-2xl border border-purple-200/80 bg-white px-5 py-3">
                <div class="flex min-w-0 items-center gap-4">
                    <div class="flex shrink-0 items-center justify-center">
                        <img
                            :src="logoUrl"
                            alt="Logo institucional"
                            :style="{ height: `${logoSize}px`, maxWidth: '160px' }"
                            class="object-contain"
                        />
                    </div>
                    <div class="min-w-0">
                        <div class="font-display text-[16.5px] leading-tight font-black tracking-tight text-[#2A0E4F] uppercase">
                            Instituto Superior Universitario Japón
                        </div>
                        <div class="mt-1 inline-block rounded-md border border-[#E5A91A]/70 bg-[#FFF8E7] px-2.5 py-0.5 font-display text-[11px] font-extrabold tracking-wider text-[#3B1868] uppercase">
                            Modalidad en Línea
                        </div>
                        <div class="mt-1 truncate text-[11px] font-semibold tracking-wide text-slate-600 uppercase">
                            {{ config.subtitle }}
                        </div>
                    </div>
                </div>

                <div class="shrink-0 border-l border-purple-100 pl-4 text-right">
                    <span class="text-[10px] font-bold tracking-widest text-[#4C2282] uppercase">Periodo</span>
                    <span class="block font-display text-[18px] leading-none font-black text-[#2A0E4F]">{{ config.period }}</span>
                    <span class="mt-1.5 inline-block rounded-full bg-[#3B1868] px-2.5 py-0.5 font-display text-[9.5px] font-bold tracking-wider text-[#F3BA2F] uppercase">
                        100% en línea
                    </span>
                </div>
            </div>

            <div class="mt-3 rounded-2xl border-b-4 border-[#E5A91A] bg-gradient-to-r from-[#2A0E4F] via-[#3B1868] to-[#2A0E4F] px-6 py-3 text-center">
                <h2 class="font-display text-[22px] leading-tight font-black tracking-wide text-[#F3BA2F] uppercase">
                    {{ config.title }}
                </h2>
                <p class="mt-1 font-display text-[13.5px] font-extrabold tracking-wider text-white uppercase">
                    Periodo Académico <span class="text-[#F3BA2F]">{{ config.period }}</span>
                    &nbsp;•&nbsp; Mes: <span class="text-[#F3BA2F]">{{ config.month }}</span>
                </p>
            </div>

            <div class="relative z-30 -mt-3 flex justify-center">
                <div class="rounded-full border border-white bg-gradient-to-r from-[#E5A91A] via-[#F3BA2F] to-[#E5A91A] px-6 py-1 font-display text-[10.5px] font-extrabold tracking-wider text-[#2A0E4F] uppercase">
                    Aulas virtuales habilitadas &nbsp;|&nbsp; Clases síncronas • Simuladores
                </div>
            </div>
        </header>

        <main class="poster-body">
            <template v-if="config.mode === 'generic'">
                <div class="space-y-5">
                    <section
                        v-for="(group, groupIndex) in groupedModules"
                        :key="group.career"
                    >
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="h-5 w-2 rounded-full bg-[#E5A91A]" />
                                <h3 class="font-display text-[15.5px] font-black tracking-wide text-[#2A0E4F] uppercase">
                                    {{ group.career }}
                                </h3>
                            </div>
                            <span
                                v-if="config.disabledBadge && group.disabledCount > 0"
                                class="rounded-full border border-[#E5A91A] bg-[#3B1868] px-3 py-1 font-display text-[10.5px] font-bold text-[#F3BA2F]"
                            >
                                {{ config.disabledBadge }}
                            </span>
                        </div>

                        <div class="flex items-center gap-4">
                            <div class="grid flex-1 gap-2.5" :style="gridStyle(group.modules.length)">
                                <article
                                    v-for="module in group.modules"
                                    :key="module.id"
                                    class="editorial-card"
                                >
                                    <div class="editorial-card-header">
                                        <div class="font-display text-[11.5px] font-extrabold tracking-wide uppercase">
                                            {{ module.nivel }}
                                            <span v-if="module.modulo"> • MÓD. {{ module.modulo }}</span>
                                        </div>
                                    </div>

                                    <div
                                        class="flex flex-1 flex-col justify-between text-slate-800"
                                        :class="isCompact(group.modules.length) ? 'space-y-1.5 p-2.5 text-[10px]' : 'space-y-2 p-3 text-[10.5px]'"
                                    >
                                        <div>
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Módulo:</span>
                                            <span class="block font-display font-extrabold leading-tight text-[#2A0E4F] uppercase">{{ module.asignatura }}</span>
                                        </div>
                                        <div>
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Docente:</span>
                                            <span class="block font-semibold leading-tight text-slate-800">{{ module.docente }}</span>
                                        </div>
                                        <div>
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Clases síncronas:</span>
                                            <div class="font-medium text-slate-700">
                                                <div
                                                    v-for="date in module.clases"
                                                    :key="date"
                                                    class="leading-tight"
                                                >
                                                    {{ formatClassDate(date) }}
                                                </div>
                                                <div v-if="module.clases.length === 0" class="leading-tight">
                                                    Consultar aula virtual
                                                </div>
                                            </div>
                                        </div>
                                        <div>
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Horario:</span>
                                            <span class="font-semibold text-slate-800">{{ module.horario }}</span>
                                        </div>
                                        <div v-if="module.fin_texto">
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Evaluación final / cierre:</span>
                                            <span class="block font-semibold leading-tight text-slate-700">{{ module.fin_texto }}</span>
                                        </div>
                                        <div
                                            class="border-t border-[#E5A91A]/60 bg-[#FFF8E7]"
                                            :class="isCompact(group.modules.length) ? '-mx-2.5 -mb-2.5 px-2.5 py-1.5' : '-mx-3 -mb-3 px-3 py-2'"
                                        >
                                            <span class="block font-display text-[8.5px] font-extrabold tracking-wider text-[#2A0E4F] uppercase">Inicio / apertura de módulo:</span>
                                            <span class="block font-display text-[10.5px] font-extrabold leading-tight text-[#3B1868]">
                                                {{ formatLongDate(module.inicio_lunes_iso) }}
                                            </span>
                                        </div>
                                    </div>
                                </article>
                            </div>

                            <div
                                v-if="groupIndex === 0 && characterVisible"
                                class="flex w-[160px] shrink-0 items-center justify-center overflow-visible"
                            >
                                <div :style="characterStyle" class="pointer-events-none flex items-center justify-center select-none">
                                    <img
                                        :src="characterUrl"
                                        alt="Personaje institucional"
                                        :style="{ width: `${characterWidth}px`, height: '220px' }"
                                        class="object-contain"
                                    />
                                </div>
                            </div>
                        </div>
                    </section>

                    <div
                        v-if="groupedModules.length === 0"
                        class="rounded-xl border border-dashed border-purple-300 bg-white p-6 text-center text-xs font-semibold text-slate-500"
                    >
                        No hay módulos habilitados para {{ config.activeMonth }} con el filtro seleccionado.
                    </div>
                </div>
            </template>

            <template v-else>
                <div v-if="selectedModule" class="space-y-3">
                    <div class="flex items-stretch gap-4">
                        <div class="flex w-[64%] shrink-0 flex-col justify-center">
                            <article class="editorial-card w-full border-2">
                                <div class="editorial-card-header px-4 py-2.5">
                                    <div class="flex flex-wrap items-center justify-center gap-2">
                                        <span class="rounded-full bg-[#E5A91A] px-2.5 py-0.5 font-display text-[10px] font-black tracking-wider text-[#2A0E4F] uppercase">
                                            {{ selectedModule.career_name }}
                                        </span>
                                        <span class="font-display text-[12.5px] font-extrabold tracking-wide text-white uppercase">
                                            • {{ selectedModule.nivel }}
                                            <span v-if="selectedModule.modulo">(MÓDULO {{ selectedModule.modulo }})</span>
                                        </span>
                                    </div>
                                </div>

                                <div class="space-y-2.5 bg-white p-4 text-[12.5px] text-slate-800">
                                    <div class="rounded-xl border border-purple-200 bg-[#F8F6FB] px-3.5 py-2.5">
                                        <span class="block font-display text-[9.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Módulo / asignatura</span>
                                        <div class="mt-0.5 font-display text-[15px] leading-snug font-black text-[#2A0E4F] uppercase">
                                            {{ selectedModule.asignatura }}
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-3 rounded-xl bg-gradient-to-r from-[#E5A91A] to-[#F3BA2F] px-3.5 py-2.5 text-[#2A0E4F]">
                                        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#2A0E4F] text-base text-[#F3BA2F]">
                                            🚀
                                        </div>
                                        <div>
                                            <span class="block font-display text-[9.5px] font-extrabold tracking-wider uppercase">Inicio / apertura del módulo</span>
                                            <span class="block font-display text-[13.5px] leading-tight font-black">
                                                {{ formatLongDate(selectedModule.inicio_lunes_iso) }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2">
                                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#3B1868] text-sm text-[#F3BA2F]">
                                            👨‍🏫
                                        </div>
                                        <div>
                                            <span class="block font-display text-[9.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">Docente tutor</span>
                                            <span class="block text-[13px] leading-tight font-bold text-slate-900">{{ selectedModule.docente }}</span>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div class="rounded-xl border border-purple-100 bg-[#F8F6FB] p-2.5">
                                            <span class="mb-1 flex items-center gap-1 font-display text-[9.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">
                                                📅 Clases síncronas
                                            </span>
                                            <div class="space-y-0.5 text-[11px] font-semibold text-slate-800">
                                                <div v-for="date in selectedModule.clases" :key="date">
                                                    {{ formatLongDate(date) }}
                                                </div>
                                                <div v-if="selectedModule.clases.length === 0">Consultar aula virtual</div>
                                            </div>
                                        </div>

                                        <div class="flex flex-col justify-between space-y-2 rounded-xl border border-purple-100 bg-[#F8F6FB] p-2.5">
                                            <div>
                                                <span class="mb-0.5 flex items-center gap-1 font-display text-[9.5px] font-extrabold tracking-wider text-[#4C2282] uppercase">
                                                    ⏰ Horario
                                                </span>
                                                <span class="text-[12px] font-bold text-[#2A0E4F]">{{ selectedModule.horario }}</span>
                                            </div>
                                            <div v-if="selectedModule.fin_texto" class="border-t border-purple-200/70 pt-1.5">
                                                <span class="block font-display text-[9px] font-extrabold tracking-wider text-[#4C2282] uppercase">
                                                    🏁 Evaluación final / cierre
                                                </span>
                                                <span class="text-[11px] font-bold text-slate-800">{{ selectedModule.fin_texto }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>

                        <div class="relative flex w-[36%] flex-col items-center justify-between overflow-hidden rounded-2xl border border-purple-200/90 bg-gradient-to-b from-[#F5F1FB] via-[#ECE4F7] to-[#E4D8F4] p-3 text-center">
                            <div class="z-20 rounded-full border border-[#E5A91A]/60 bg-[#2A0E4F] px-3 py-1 font-display text-[9.5px] font-extrabold tracking-wider text-[#F3BA2F] uppercase">
                                Modalidad en línea • Aulas virtuales
                            </div>

                            <div v-if="characterVisible" class="relative z-10 my-auto flex items-center justify-center overflow-visible py-1">
                                <div :style="characterStyle" class="pointer-events-none flex items-center justify-center select-none">
                                    <img
                                        :src="characterUrl"
                                        alt="Personaje institucional"
                                        :style="{ width: `${characterWidth}px`, height: '235px' }"
                                        class="object-contain"
                                    />
                                </div>
                            </div>

                            <div class="z-20 w-full rounded-xl border border-purple-200/80 bg-white/90 px-2.5 py-2">
                                <div class="font-display text-[10.5px] leading-tight font-black text-[#2A0E4F] uppercase">
                                    ¡Éxitos en este nuevo módulo!
                                </div>
                                <div class="mt-0.5 text-[9.5px] font-semibold text-[#4C2282]">Aprendizaje activo</div>
                            </div>
                        </div>
                    </div>

                    <div v-if="cronograma" class="cronograma-wrapper">
                        <table class="cronograma-table">
                            <thead>
                                <tr>
                                    <th colspan="8" class="crono-month-bar">{{ cronograma.title }}</th>
                                </tr>
                                <tr>
                                    <th class="crono-dow-cell">SEM</th>
                                    <th class="crono-dow-cell">LUN</th>
                                    <th class="crono-dow-cell">MAR</th>
                                    <th class="crono-dow-cell">MIÉ</th>
                                    <th class="crono-dow-cell">JUE</th>
                                    <th class="crono-dow-cell">VIE</th>
                                    <th class="crono-dow-cell">SÁB</th>
                                    <th class="crono-dow-cell">DOM</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="week in cronograma.weeks" :key="week.monday">
                                    <tr>
                                        <td class="crono-week-cell">{{ week.number }}</td>
                                        <td v-for="day in week.days" :key="`d-${day.iso}`" class="crono-day-num">
                                            {{ day.number }}
                                            <span v-if="day.monthTag" class="ml-0.5 text-[7.5px] font-extrabold text-[#4C2282]">{{ day.monthTag }}</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="crono-act-empty" />
                                        <td
                                            v-for="day in week.days"
                                            :key="`a-${day.iso}`"
                                            :class="
                                                day.kind === 'sync'
                                                    ? 'crono-act-sync'
                                                    : day.kind === 'final'
                                                      ? 'crono-act-final'
                                                      : day.kind === 'event'
                                                        ? eventClass(day.color ?? undefined)
                                                        : 'crono-act-pao'
                                            "
                                        >
                                            <div>{{ day.label }}</div>
                                            <div v-if="day.sub" class="mt-0.5 text-[7.8px] text-[#F3BA2F]">{{ day.sub }}</div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div v-else class="rounded-xl border border-dashed border-purple-300 bg-white p-8 text-center text-sm font-semibold text-slate-500">
                    No hay módulos habilitados en {{ config.activeMonth }}. Activa al menos uno en la pestaña Módulos.
                </div>
            </template>
        </main>

        <footer class="poster-footer">
            <div class="pb-1.5 text-center font-display text-[12px] font-extrabold tracking-wide text-[#2A0E4F] uppercase">
                Docentes que <span class="text-[#D97706]">inspiran</span>, educación que <span class="text-[#D97706]">transforma</span>
            </div>
            <div class="flex items-center justify-between border-t-4 border-[#E5A91A] bg-[#2A0E4F] px-8 py-2.5 text-xs text-white">
                <div class="flex items-center gap-2 font-bold tracking-wide">
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-[#E5A91A] text-[11px] font-black text-[#2A0E4F]">🌐</span>
                    <span>www.itsjapon.edu.ec</span>
                </div>
                <div class="flex items-center gap-2 font-semibold">
                    <span class="text-[#F3BA2F]">SÍGUENOS:</span>
                    <span>@itsjapon</span>
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white text-[10px] font-black text-[#2A0E4F]">f</span>
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white text-[10px] font-black text-[#2A0E4F]">in</span>
                    <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white text-[10px] font-black text-[#2A0E4F]">▶</span>
                </div>
            </div>
        </footer>
    </div>
</template>

<style scoped>
.font-display {
    font-family: 'Montserrat', sans-serif;
}

.poster-canvas {
    width: 820px;
    min-height: 1020px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    overflow: hidden;
    border: 1px solid #d8cde8;
    border-radius: 16px;
    background: linear-gradient(180deg, #ffffff 0%, #f8f6fb 55%, #f2edf9 100%);
    box-shadow: 0 22px 45px -15px rgba(42, 14, 79, 0.25);
    font-family: 'Plus Jakarta Sans', sans-serif;
}

.poster-canvas.mode-individual {
    width: 840px;
    min-height: unset;
    justify-content: flex-start;
}

.poster-header {
    padding: 20px 32px 12px;
    position: relative;
    z-index: 20;
}

.poster-body {
    padding: 8px 32px;
    position: relative;
    z-index: 20;
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.mode-individual .poster-header {
    padding: 16px 28px 8px;
}

.mode-individual .poster-body {
    padding: 10px 28px;
}

.poster-footer {
    margin-top: 8px;
    position: relative;
    z-index: 20;
}

.editorial-card {
    position: relative;
    z-index: 15;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1.5px solid #3b1868;
    border-radius: 14px;
    background: #ffffff;
}

.editorial-card-header {
    border-bottom: 2.5px solid #e5a91a;
    background: linear-gradient(90deg, #2a0e4f 0%, #3b1868 55%, #4c2282 100%);
    padding: 8px 12px;
    text-align: center;
    color: #ffffff;
}

.cronograma-wrapper {
    overflow: hidden;
    border: 1.5px solid #3b1868;
    border-radius: 12px;
    background: #ffffff;
}

.cronograma-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    font-family: 'Plus Jakarta Sans', sans-serif;
}

.cronograma-table th,
.cronograma-table td {
    border: 1px solid #cbd5e1;
    text-align: center;
    vertical-align: middle;
}

.cronograma-table .crono-month-bar {
    border-color: #3b1868;
    border-bottom: 2px solid #e5a91a;
    background: linear-gradient(90deg, #2a0e4f 0%, #4c2282 50%, #2a0e4f 100%);
    padding: 5px 8px;
    font-family: 'Montserrat', sans-serif;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.08em;
    color: #ffffff;
    text-transform: uppercase;
}

.cronograma-table .crono-dow-cell {
    border-color: #cbd5e1;
    background: #f3eef9;
    padding: 3px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 8.5px;
    font-weight: 800;
    letter-spacing: 0.05em;
    color: #2a0e4f;
}

.cronograma-table .crono-week-cell {
    width: 7%;
    background: #4c2282;
    padding: 3px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 10.5px;
    font-weight: 800;
    color: #ffffff;
}

.cronograma-table .crono-day-num {
    width: 13.28%;
    background: #fce588;
    padding: 2.5px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 10px;
    font-weight: 800;
    color: #1e293b;
}

.cronograma-table .crono-act-empty {
    background: #ffffff;
}

.cronograma-table .crono-act-pao {
    background: #ffffff;
    padding: 5px 2px;
    font-size: 9.5px;
    font-weight: 700;
    color: #1e293b;
}

.cronograma-table .crono-act-sync {
    background: #4c2282;
    padding: 4px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 8.2px;
    font-weight: 800;
    line-height: 1.15;
    color: #ffffff;
}

.cronograma-table .crono-act-final {
    background: #fff3cd;
    padding: 4px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 8px;
    font-weight: 800;
    line-height: 1.15;
    color: #2a0e4f;
}

.cronograma-table .crono-act-blue {
    background: #5b9bd5;
    padding: 4px 2px;
    font-family: 'Montserrat', sans-serif;
    font-size: 8px;
    font-weight: 800;
    line-height: 1.15;
    color: #0f172a;
}
</style>
