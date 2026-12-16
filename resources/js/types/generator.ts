export type CareerOption = {
    id: number;
    name: string;
    short_name: string | null;
};

export type CronogramaEvent = {
    date: string;
    label: string;
    color: string;
};

export type ModuleRecord = {
    id: number;
    career_id: number;
    career_name: string | null;
    mes: string;
    nivel: string;
    modulo: string | null;
    asignatura: string;
    docente: string;
    inicio_lunes_iso: string;
    fin_iso: string | null;
    fin_texto: string | null;
    clases: string[];
    cronograma_eventos: CronogramaEvent[];
    horario: string;
    habilitado: boolean;
    sort_order: number;
};

export type CharacterTransform = {
    scale: number;
    x: number;
    y: number;
};

export type GeneratorConfig = {
    activeMonth: string;
    period: string;
    month: string;
    title: string;
    subtitle: string;
    disabledBadge: string | null;
    mode: 'generic' | 'individual';
    genericLevelFilter: string;
    selectedProfessor: string;
    selectedModuleId: number | null;
};

export type GeneratorSettings = {
    logo_url: string | null;
    logo_size_px: number;
    character_url: string | null;
    character_visible: boolean;
    character_generic: CharacterTransform;
    character_individual: CharacterTransform;
    schedule_visible: boolean;
    config: GeneratorConfig;
};

export type GeneratorDefaults = {
    logo_url: string;
    character_url: string;
};

export type GeneratorProps = {
    careers: CareerOption[];
    modules: ModuleRecord[];
    settings: GeneratorSettings;
    defaults: GeneratorDefaults;
    isAdmin: boolean;
};

export type ModuleForm = {
    career_id: number | null;
    nivel: string;
    modulo: string;
    asignatura: string;
    docente: string;
    inicio_lunes_iso: string;
    fin_iso: string;
    fin_texto: string;
    horario: string;
    clases_text: string;
    eventos_text: string;
    habilitado: boolean;
};
