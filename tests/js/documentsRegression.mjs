import assert from 'node:assert/strict';
import { documentRows, fileSize, uploadedCount, uploadMode } from '../../resources/js/lib/documents.ts';

/*
 * Documents tab: rows (Important first), uploaded count, what an upload
 * does for each type, and file sizes.
 */

const file = (id, type, extra = {}) => ({ id, type, name: `${type}.pdf`, mime: 'application/pdf', size: 1000, version: 1, isImage: false, isCover: false, typeChecked: false, uploadedBy: null, uploadedAt: '', url: '', ...extra });
const data = {
    files: [file(1, 'export_certificate'), file(2, 'copy_bl', { version: 2 }), file(3, 'copy_bl'), file(4, 'yard_pictures')],
    types: ['auction_sheet', 'auction_document', 'export_certificate', 'copy_bl', 'yard_pictures'],
    important: ['export_certificate', 'auction_document'],
    multiple: ['yard_pictures'],
    versioned: ['copy_bl'],
    missingImportant: [],
    coverUrl: null,
    maxMb: 30,
    accept: [],
};

const rows = documentRows(data);
assert.deepEqual(rows.important.map((r) => r.type), ['export_certificate', 'auction_document']);
assert.deepEqual(rows.other.map((r) => r.type), ['auction_sheet', 'copy_bl', 'yard_pictures']);
assert.equal(rows.other[1].files.length, 2);
assert.equal(rows.important[1].files.length, 0);

assert.equal(uploadedCount(data), 3);

assert.equal(uploadMode(data, 'copy_bl'), 'version');
assert.equal(uploadMode(data, 'yard_pictures'), 'add');
assert.equal(uploadMode(data, 'export_certificate'), 'replace');
assert.equal(uploadMode(data, 'auction_sheet'), 'new');

assert.equal(fileSize(340 * 1024), '340 KB');
assert.equal(fileSize(1.25 * 1024 * 1024), '1.3 MB');
assert.equal(fileSize(10), '1 KB');

console.log('documentsRegression: ok');
