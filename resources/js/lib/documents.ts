/**
 * Documents tab (design `docsTab()`): one row per document type, Important
 * first, with its files (Copy BL keeps every version, yard photos several).
 * Pure, tested in tests/js/documentsRegression.mjs.
 */
export type DocumentFile = {
    id: number;
    type: string;
    name: string;
    mime: string;
    size: number;
    version: number;
    isImage: boolean;
    isCover: boolean;
    typeChecked: boolean;
    uploadedBy: string | null;
    uploadedAt: string;
    url: string;
};

export type DocumentsData = {
    files: DocumentFile[];
    types: string[];
    important: string[];
    multiple: string[];
    versioned: string[];
    missingImportant: string[];
    coverUrl: string | null;
    maxMb: number;
    accept: string[];
};

export type DocumentRow = {
    type: string;
    important: boolean;
    files: DocumentFile[];
};

/** Rows for the tab: the important types, then the others, in catalogue order. */
export function documentRows(data: DocumentsData): {
    important: DocumentRow[];
    other: DocumentRow[];
} {
    const row = (type: string): DocumentRow => ({
        type,
        important: data.important.includes(type),
        files: data.files.filter((file) => file.type === type),
    });

    return {
        important: data.important.map(row),
        other: data.types.filter((t) => !data.important.includes(t)).map(row),
    };
}

/** How many document types have a file. */
export function uploadedCount(data: DocumentsData): number {
    return new Set(data.files.map((file) => file.type)).size;
}

/** What uploading this type does: add a version, add photos, replace, or a first file. */
export function uploadMode(
    data: DocumentsData,
    type: string,
): 'version' | 'add' | 'replace' | 'new' {
    if (data.versioned.includes(type)) {
        return 'version';
    }

    if (data.multiple.includes(type)) {
        return 'add';
    }

    return data.files.some((file) => file.type === type) ? 'replace' : 'new';
}

/** "1.2 MB", "340 KB". */
export function fileSize(bytes: number): string {
    return bytes >= 1024 * 1024
        ? `${(bytes / 1024 / 1024).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
