/**
 * DTO КП — transport-типы из backend (план §11.2: shared/api — DTO,
 * не доменные правила). Деньги/количества приходят decimal strings.
 */

export type ProposalStatus = 'draft' | 'issued' | 'archived';

export interface ProposalListItem {
    id: number;
    number: string | null;
    status: ProposalStatus;
    title: string | null;
    total_min: string | null;
    total_max: string | null;
    has_draft: boolean;
    versions_count: number;
    updated_at: string | null;
}

export type ProposalSortField =
    | 'number'
    | 'title'
    | 'status'
    | 'total'
    | 'updated_at';

export type SortDirection = 'asc' | 'desc';

export interface ProposalIndexFilters {
    status?: string;
    search_product?: string;
    search_number?: string;
    sort?: ProposalSortField;
    sort_dir?: SortDirection;
}

export interface ProposalItemInput {
    catalog_item_id: number | null;
    name: string;
    description: string | null;
    unit: string | null;
    image?: string | null;
    quantity_min: string;
    quantity_max: string;
    unit_price: string;
}

export type SectionType =
    | 'items'
    | 'stages'
    | 'custom'
    | 'table'
    | 'license'
    | 'price_badge';

/** Настройки оформления публичного документа (этап 6). null-поля цветов = тема по умолчанию. */
export type ProposalDesignFont = 'system' | 'onest' | 'serif';
export type ProposalDesignBackgroundMode = 'cover' | 'repeat' | 'center';
export type ProposalDesignLogoAlign = 'left' | 'center' | 'right';

export interface ProposalDesignColors {
    header_bg: string | null;
    footer_bg: string | null;
    body_bg: string | null;
    text: string | null;
    heading: string | null;
}

export interface ProposalDesign {
    colors: ProposalDesignColors;
    font: ProposalDesignFont;
    background_image: { path: string | null; mode: ProposalDesignBackgroundMode };
    logo_align: ProposalDesignLogoAlign;
}

export function defaultProposalDesign(): ProposalDesign {
    return {
        colors: { header_bg: null, footer_bg: null, body_bg: null, text: null, heading: null },
        font: 'system',
        background_image: { path: null, mode: 'cover' },
        logo_align: 'left',
    };
}

/** Защитный разбор пейлоада (сервер валидирует VO, фронт только отображает). */
export function parseProposalDesign(raw: unknown): ProposalDesign {
    const fallback = defaultProposalDesign();
    if (typeof raw !== 'object' || raw === null) {
        return fallback;
    }
    const input = raw as Record<string, unknown>;
    const colors = (typeof input.colors === 'object' && input.colors !== null ? input.colors : {}) as Record<string, unknown>;
    const background = (typeof input.background_image === 'object' && input.background_image !== null ? input.background_image : {}) as Record<string, unknown>;
    const color = (key: keyof ProposalDesignColors): string | null =>
        typeof colors[key] === 'string' ? (colors[key] as string) : null;
    const font = input.font;
    const mode = background.mode;
    const align = input.logo_align;
    return {
        colors: {
            header_bg: color('header_bg'),
            footer_bg: color('footer_bg'),
            body_bg: color('body_bg'),
            text: color('text'),
            heading: color('heading'),
        },
        font: font === 'onest' || font === 'serif' ? font : 'system',
        background_image: {
            path: typeof background.path === 'string' ? background.path : null,
            mode: mode === 'repeat' || mode === 'center' ? mode : 'cover',
        },
        logo_align: align === 'center' || align === 'right' ? align : 'left',
    };
}

export interface ProposalSectionInput {
    type: SectionType;
    enabled: boolean;
    payload: Record<string, unknown>;
}

export interface ProposalDraftData {
    id: number;
    branch_id: number;
    branch_name: string;
    lock_version: number;
    title: string;
    subtitle: string | null;
    client_name: string | null;
    client_contact: string | null;
    manager_name: string | null;
    manager_email: string | null;
    manager_phone: string | null;
    note: string | null;
    total_min: string;
    total_max: string;
    items: ProposalItemInput[];
    sections: ProposalSectionInput[];
    design: ProposalDesign | null;
}

export interface ProposalVersionData {
    id: number;
    version: number;
    state: 'draft' | 'issued' | 'superseded';
    title: string;
    issued_at: string | null;
    total_min: string;
    total_max: string;
}

export interface ProposalBranchData {
    id: number;
    name: string;
    is_main: boolean;
    has_public_link: boolean;
    /** Публичный URL ветки; null — ссылки нет или токен старой ссылки не хранился (нужен rotate). */
    public_url: string | null;
    current_version: ProposalVersionData | null;
    draft_version: { id: number } | null;
}

export interface ProposalEditPayload {
    id: number;
    number: string | null;
    status: ProposalStatus;
    template_id: number | null;
    project_id: number | null;
    has_public_link: boolean;
    /** Публичный URL основной ссылки; null — ссылки нет или токен старой ссылки не хранился (нужен rotate). */
    public_url: string | null;
    preview_url: string | null;
    /** Авторизованный URL фона документа (превью в редакторе); null — фона нет. */
    design_image_url: string | null;
    active_branch: string | null;
    branches: ProposalBranchData[];
    versions: ProposalVersionListItem[];
    draft: ProposalDraftData | null;
    current_version: ProposalVersionData | null;
}

/** Версия в списке для форков: id + номер + ветка-владелец. */
export interface ProposalVersionListItem {
    id: number;
    version: number;
    state: 'draft' | 'issued' | 'superseded';
    branch_name: string;
}

export interface ProposalTemplateOption {
    id: number;
    name: string;
    default_title: string;
}

export interface ProposalTemplateListItem {
    id: number;
    name: string;
    description: string | null;
    default_title: string;
    active: boolean;
}

/** Отличие snapshot-строки черновика от актуального справочника. */
export interface CatalogDiffEntry {
    position: number;
    catalog_item_id: number;
    name: { current: string; catalog: string };
    unit: { current: string | null; catalog: string | null };
    unit_price: { current: string; catalog: string };
    image: { current: string | null; catalog: string | null };
    changed: boolean;
}

/** Десятичная строка → локальный формат сумм; только отображение. */
export function formatMoney(value: string | null | undefined): string {
    if (value == null) return '—';
    const [rubles, kopecks = '00'] = value.split('.');
    const grouped = rubles.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    return `${grouped},${kopecks} ₽`;
}

export function formatQuantityRange(min: string, max: string): string {
    return min === max ? min : `${min}–${max}`;
}
