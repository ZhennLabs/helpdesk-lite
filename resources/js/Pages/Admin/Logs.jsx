import React, { useState, useMemo } from 'react';
import { Link } from '@inertiajs/react';
import { Icon } from '@iconify/react';
import AppLayout from '@/Layouts/AppLayout';
import DataTable from '@/Components/DataTable';
import Tooltip from '@/Components/Tooltip';
import { jsPDF } from 'jspdf';

export default function Logs({
    logs = [],
    stats = {},
    filters = {},
    categories: propCategories = [],
    master_units: propMasterUnits = [],
    technicians: propTechnicians = [],
}) {
    const [selectedStatus, setSelectedStatus] = useState(filters.status || 'all');
    const [categoryFilter, setCategoryFilter] = useState(filters.category || '');
    const [unitFilter, setUnitFilter] = useState(filters.unit || '');
    const [subUnitFilter, setSubUnitFilter] = useState(filters.sub_unit || '');
    const [technicianFilter, setTechnicianFilter] = useState(filters.technician || '');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [detailLog, setDetailLog] = useState(null);

    const masterUnits = Array.isArray(propMasterUnits) ? propMasterUnits : [];

    const uniqueCategories = useMemo(() => {
        const set = new Set();
        (Array.isArray(propCategories) ? propCategories : []).forEach((c) => {
            if (c?.name) set.add(c.name);
        });
        logs.forEach((l) => {
            if (l.category?.name) set.add(l.category.name);
        });
        return [...set].sort((a, b) => a.localeCompare(b));
    }, [propCategories, logs]);

    const uniqueUnits = useMemo(() => {
        const set = new Set();
        masterUnits.forEach((u) => {
            if (u?.name) set.add(u.name);
        });
        logs.forEach((l) => {
            if (l.ticket_unit && l.ticket_unit !== '-') set.add(l.ticket_unit);
        });
        return [...set].sort((a, b) => a.localeCompare(b));
    }, [masterUnits, logs]);

    const uniqueSubUnits = useMemo(() => {
        const set = new Set();
        if (unitFilter) {
            const matchedUnit = masterUnits.find((u) => u?.name === unitFilter);
            const subs = matchedUnit?.sub_units || matchedUnit?.subUnits || [];
            subs.forEach((s) => {
                if (s?.name) set.add(s.name);
            });
            logs.forEach((l) => {
                if (l.ticket_unit === unitFilter && l.ticket_sub_unit && l.ticket_sub_unit !== '-') {
                    set.add(l.ticket_sub_unit);
                }
            });
        } else {
            masterUnits.forEach((u) => {
                const subs = u?.sub_units || u?.subUnits || [];
                subs.forEach((s) => {
                    if (s?.name) set.add(s.name);
                });
            });
            logs.forEach((l) => {
                if (l.ticket_sub_unit && l.ticket_sub_unit !== '-') {
                    set.add(l.ticket_sub_unit);
                }
            });
        }
        return [...set].sort((a, b) => a.localeCompare(b));
    }, [masterUnits, logs, unitFilter]);

    const technicianOptions = useMemo(() => {
        const map = new Map();
        (Array.isArray(propTechnicians) ? propTechnicians : []).forEach((t) => {
            if (t?.id) {
                map.set(String(t.id), { id: String(t.id), name: t.name, role: t.role });
            }
        });
        logs.forEach((l) => {
            [l.assigned_to, l.resolved_by].forEach((p) => {
                if (p?.id && !map.has(String(p.id))) {
                    map.set(String(p.id), { id: String(p.id), name: p.name, role: p.role });
                }
            });
        });
        return [...map.values()].sort((a, b) => a.name.localeCompare(b.name));
    }, [propTechnicians, logs]);

    const handleUnitChange = (val) => {
        setUnitFilter(val);
        setSubUnitFilter('');
    };

    const activeFilterCount = [
        selectedStatus !== 'all',
        Boolean(categoryFilter),
        Boolean(unitFilter),
        Boolean(subUnitFilter),
        Boolean(technicianFilter),
        Boolean(dateFrom),
        Boolean(dateTo),
    ].filter(Boolean).length;

    const hasActiveFilters = activeFilterCount > 0;

    const resetFilters = () => {
        setSelectedStatus('all');
        setCategoryFilter('');
        setUnitFilter('');
        setSubUnitFilter('');
        setTechnicianFilter('');
        setDateFrom('');
        setDateTo('');
    };

    const filteredLogs = useMemo(() => {
        return logs.filter((l) => {
            if (selectedStatus !== 'all' && l.status !== selectedStatus) return false;
            if (categoryFilter && l.category?.name !== categoryFilter) return false;
            if (unitFilter && l.ticket_unit !== unitFilter) return false;
            if (subUnitFilter && l.ticket_sub_unit !== subUnitFilter) return false;
            if (technicianFilter) {
                if (technicianFilter === 'unassigned') {
                    if (l.handler) return false;
                } else {
                    const assignedId = l.assigned_to?.id ? String(l.assigned_to.id) : '';
                    const resolvedId = l.resolved_by?.id ? String(l.resolved_by.id) : '';
                    if (assignedId !== technicianFilter && resolvedId !== technicianFilter) {
                        return false;
                    }
                }
            }
            if (dateFrom && (!l.created_date || l.created_date < dateFrom)) return false;
            if (dateTo && (!l.created_date || l.created_date > dateTo)) return false;
            return true;
        });
    }, [logs, selectedStatus, categoryFilter, unitFilter, subUnitFilter, technicianFilter, dateFrom, dateTo]);

    const displayStats = useMemo(() => {
        if (!hasActiveFilters) {
            return {
                total: stats.total || logs.length,
                resolved: stats.resolved || 0,
                in_progress: stats.in_progress || 0,
                with_photos: stats.with_photos || 0,
            };
        }
        return {
            total: filteredLogs.length,
            resolved: filteredLogs.filter((l) => l.status === 'resolved' || l.status === 'closed').length,
            in_progress: filteredLogs.filter((l) => l.status === 'in_progress').length,
            with_photos: filteredLogs.filter((l) => l.before_photo && l.after_photo).length,
        };
    }, [hasActiveFilters, stats, logs.length, filteredLogs]);

    const exportToPdf = () => {
        const doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
        const pageW = doc.internal.pageSize.getWidth();
        const pageH = doc.internal.pageSize.getHeight();
        let y = 14;

        doc.setFontSize(13);
        doc.setFont('helvetica', 'bold');
        doc.text('Laporan Penanganan Tiket - Helpdesk Lite', 14, y);
        y += 5;

        doc.setFontSize(8.5);
        doc.setFont('helvetica', 'normal');
        doc.setTextColor(100);
        doc.text(`Dicetak: ${new Date().toLocaleString('id-ID')} | Total Tiket: ${filteredLogs.length}`, 14, y);
        y += 7;

        const cols = [
            { label: 'No. Tiket', x: 14, w: 26 },
            { label: 'Pembuat Tiket', x: 41, w: 34 },
            { label: 'Unit', x: 76, w: 28 },
            { label: 'Masalah', x: 105, w: 46 },
            { label: 'Petugas Selesai', x: 152, w: 34 },
            { label: 'Status', x: 187, w: 22 },
            { label: 'Catatan Penyelesaian', x: 210, w: pageW - 224 },
        ];

        const drawHeader = () => {
            doc.setFillColor(241, 245, 249);
            doc.rect(14, y, pageW - 28, 7, 'F');
            doc.setFontSize(8);
            doc.setFont('helvetica', 'bold');
            doc.setTextColor(30, 41, 59);
            cols.forEach((c) => doc.text(c.label, c.x + 1, y + 4.8));
            y += 9;
        };

        drawHeader();
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(7.5);
        doc.setTextColor(51, 65, 85);

        filteredLogs.forEach((row) => {
            const subjLines = doc.splitTextToSize(row.ticket_subject || '-', cols[3].w - 2);
            const noteLines = doc.splitTextToSize(row.resolution_note || '-', cols[6].w - 2);
            const maxLines = Math.max(subjLines.length, noteLines.length, 1);
            const rowH = Math.max(6.5, maxLines * 3.8 + 2.5);

            if (y + rowH > pageH - 12) {
                doc.addPage();
                y = 14;
                drawHeader();
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(7.5);
                doc.setTextColor(51, 65, 85);
            }

            const handlerText = row.resolved_by?.name || row.assigned_to?.name || 'Belum ditugaskan';

            doc.text((row.ticket_number || '-').slice(0, 15), cols[0].x + 1, y + 3.5);
            doc.text((row.reporter_name || '-').slice(0, 20), cols[1].x + 1, y + 3.5);
            doc.text((row.ticket_unit || '-').slice(0, 16), cols[2].x + 1, y + 3.5);
            doc.text(subjLines, cols[3].x + 1, y + 3.5);
            doc.text(handlerText.slice(0, 20), cols[4].x + 1, y + 3.5);
            doc.text((row.status_label || '-').slice(0, 12), cols[5].x + 1, y + 3.5);
            doc.text(noteLines, cols[6].x + 1, y + 3.5);

            doc.setDrawColor(226, 232, 240);
            doc.line(14, y + rowH - 0.5, pageW - 14, y + rowH - 0.5);
            y += rowH;
        });

        doc.save(`laporan-tiket-${new Date().toISOString().slice(0, 10)}.pdf`);
    };

    const exportToExcel = () => {
        const params = new URLSearchParams();
        if (selectedStatus !== 'all') params.set('status', selectedStatus);
        if (categoryFilter) params.set('category', categoryFilter);
        if (unitFilter) params.set('unit', unitFilter);
        if (subUnitFilter) params.set('sub_unit', subUnitFilter);
        if (technicianFilter) params.set('technician', technicianFilter);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        window.location.href = `/admin/logs/export?${params.toString()}`;
    };

    const renderStatusBadge = (status, label) => {
        if (status === 'resolved') {
            return (
                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
                    <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                    <span>{label}</span>
                </span>
            );
        }
        if (status === 'closed') {
            return (
                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap">
                    <span className="w-1.5 h-1.5 rounded-full bg-slate-400" />
                    <span>{label}</span>
                </span>
            );
        }
        if (status === 'in_progress') {
            return (
                <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200 whitespace-nowrap">
                    <span className="w-1.5 h-1.5 rounded-full bg-blue-500" />
                    <span>{label}</span>
                </span>
            );
        }
        return (
            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">
                <span className="w-1.5 h-1.5 rounded-full bg-amber-500" />
                <span>{label}</span>
            </span>
        );
    };

    const columns = [
        {
            key: 'ticket_number',
            label: 'No. Tiket & Waktu',
            align: 'left',
            sortable: true,
            render: (row) => (
                <div className="flex flex-col whitespace-nowrap">
                    <span className="font-mono text-xs font-bold text-brand-700 bg-brand-50 px-2 py-0.5 rounded-md border border-brand-200/60 inline-flex items-center gap-1 w-fit">
                        <Icon icon="ph:ticket-bold" className="w-3 h-3" />
                        {row.ticket_number}
                    </span>
                    <span className="text-[11px] text-slate-500 mt-1">{row.created_at}</span>
                </div>
            ),
        },
        {
            key: 'reporter_name',
            label: 'Pembuat Tiket',
            align: 'left',
            sortable: true,
            render: (row) => (
                <div className="max-w-[160px]">
                    <p className="text-xs font-bold text-slate-900 truncate">{row.reporter_name}</p>
                    <p className="text-[10px] text-slate-500 truncate">
                        {row.ticket_unit}
                        {row.ticket_sub_unit && row.ticket_sub_unit !== '-' ? ` • ${row.ticket_sub_unit}` : ''}
                    </p>
                </div>
            ),
        },
        {
            key: 'ticket_subject',
            label: 'Masalah & Kategori',
            align: 'left',
            sortable: true,
            render: (row) => (
                <div className="max-w-[200px]">
                    <p className="text-xs font-semibold text-slate-800 line-clamp-2" title={row.ticket_subject}>
                        {row.ticket_subject}
                    </p>
                    {row.category && (
                        <span className="inline-block mt-1 text-[10px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded">
                            {row.category.name}
                        </span>
                    )}
                </div>
            ),
        },
        {
            key: 'handler.name',
            label: 'Petugas & Penyelesaian',
            align: 'left',
            sortable: true,
            sortValue: (row) => row.handler?.name || '',
            render: (row) => (
                <div className="max-w-[260px]">
                    {row.handler ? (
                        <div className="flex items-center gap-2 mb-1">
                            <img
                                src={row.handler.avatar_url || `https://ui-avatars.com/api/?name=${encodeURIComponent(row.handler.name)}&background=0D9488&color=fff`}
                                alt={row.handler.name}
                                className="w-6 h-6 rounded-lg object-cover ring-1 ring-slate-200 shrink-0"
                            />
                            <div className="min-w-0">
                                <p className="text-xs font-bold text-slate-900 truncate leading-tight">
                                    {row.handler.name}
                                </p>
                                <span className={`text-[9px] font-bold uppercase ${row.handler.role === 'teknisi' ? 'text-teal-700' : 'text-indigo-700'}`}>
                                    {row.resolved_by ? 'Diselesaikan • ' : 'Ditugaskan • '}
                                    {row.handler.role === 'teknisi' ? 'Teknisi' : 'Admin'}
                                </span>
                            </div>
                        </div>
                    ) : (
                        <p className="text-[11px] text-slate-400 italic mb-1">Belum ada petugas</p>
                    )}
                    <p className="text-[11px] text-slate-600 line-clamp-2 leading-snug" title={row.resolution_note}>
                        {row.resolution_note !== '-' ? row.resolution_note : <span className="text-slate-400 italic">Belum ada catatan</span>}
                    </p>
                </div>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            align: 'center',
            sortable: true,
            render: (row) => (
                <div className="flex flex-col items-center gap-1">
                    {renderStatusBadge(row.status, row.status_label)}
                    {row.resolved_at && row.resolved_at !== '-' && (
                        <span className="text-[10px] text-slate-400 whitespace-nowrap">{row.resolved_at}</span>
                    )}
                </div>
            ),
        },
        {
            key: 'photos',
            label: 'Foto Before / After',
            align: 'center',
            sortable: false,
            render: (row) => (
                (row.before_photo || row.after_photo) ? (
                    <div className="flex items-center justify-center gap-1.5">
                        {row.before_photo ? (
                            <Tooltip text="Lihat Foto Before">
                                <a
                                    href={row.before_photo}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="block w-10 h-10 rounded-lg overflow-hidden border border-slate-200 hover:border-brand-500 transition shadow-2xs"
                                >
                                    <img src={row.before_photo} alt="Before" className="w-full h-full object-cover" />
                                </a>
                            </Tooltip>
                        ) : (
                            <span className="w-10 h-10 rounded-lg border border-dashed border-slate-200 flex items-center justify-center text-[9px] text-slate-400">-</span>
                        )}
                        {row.after_photo ? (
                            <Tooltip text="Lihat Foto After">
                                <a
                                    href={row.after_photo}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="block w-10 h-10 rounded-lg overflow-hidden border border-emerald-200 hover:border-emerald-500 transition shadow-2xs"
                                >
                                    <img src={row.after_photo} alt="After" className="w-full h-full object-cover" />
                                </a>
                            </Tooltip>
                        ) : (
                            <span className="w-10 h-10 rounded-lg border border-dashed border-slate-200 flex items-center justify-center text-[9px] text-slate-400">-</span>
                        )}
                    </div>
                ) : (
                    <span className="text-[11px] text-slate-400 italic">Belum ada</span>
                )
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            align: 'right',
            sortable: false,
            render: (row) => (
                <div className="flex items-center justify-center gap-1.5">
                    <Tooltip text="Lihat Detail Laporan">
                        <button
                            type="button"
                            onClick={() => setDetailLog(row)}
                            className="p-1.5 text-slate-600 hover:text-brand-700 hover:bg-brand-50 rounded-lg transition"
                        >
                            <Icon icon="ph:eye-bold" className="w-4 h-4" />
                        </button>
                    </Tooltip>
                    {row.ticket_number && row.ticket_number !== '-' && (
                        <Tooltip text="Buka Tiket di Dashboard">
                            <Link
                                href={`/admin/dashboard?search=${encodeURIComponent(row.ticket_number)}`}
                                className="p-1.5 text-brand-600 hover:text-brand-800 hover:bg-brand-50 rounded-lg transition"
                            >
                                <Icon icon="ph:arrow-square-out-bold" className="w-4 h-4" />
                            </Link>
                        </Tooltip>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Laporan Penanganan Tiket - Admin">

            <div className="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2.5">
                        <Icon icon="ph:clipboard-text-bold" className="w-7 h-7 text-brand-600" />
                        <span>Laporan Penanganan Tiket</span>
                    </h1>
                    <p className="mt-1 text-xs text-slate-500">
                        Rekapitulasi pembuat tiket, petugas yang menangani/menyelesaikan, catatan penyelesaian, serta foto Before &amp; After.
                    </p>
                </div>

                <div className="flex items-center gap-2">
                    <Tooltip text="Export ke PDF">
                        <button
                            type="button"
                            onClick={exportToPdf}
                            className="p-2.5 bg-white hover:bg-rose-50 text-rose-600 rounded-xl border border-slate-200/80 hover:border-rose-200 shadow-xs transition"
                        >
                            <Icon icon="ph:file-pdf-bold" className="w-4 h-4" />
                        </button>
                    </Tooltip>
                    <Tooltip text="Export ke Excel">
                        <button
                            type="button"
                            onClick={exportToExcel}
                            className="p-2.5 bg-white hover:bg-emerald-50 text-emerald-600 rounded-xl border border-slate-200/80 hover:border-emerald-200 shadow-xs transition"
                        >
                            <Icon icon="ph:file-xls-bold" className="w-4 h-4" />
                        </button>
                    </Tooltip>
                    <Link
                        href="/admin/dashboard"
                        className="inline-flex items-center gap-2 px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs rounded-xl border border-slate-200/80 shadow-xs transition"
                    >
                        <Icon icon="ph:squares-four-bold" className="w-4 h-4 text-brand-600" />
                        <span>Dashboard Tiket</span>
                    </Link>
                </div>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3.5 mb-6">
                <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-slate-500">Total Tiket</span>
                        <div className="w-8 h-8 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center">
                            <Icon icon="ph:ticket-bold" className="w-4 h-4 text-brand-600" />
                        </div>
                    </div>
                    <p className="mt-2 text-2xl font-extrabold text-slate-900">{displayStats.total}</p>
                </div>

                <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-emerald-600">Selesai / Ditutup</span>
                        <div className="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                            <Icon icon="ph:check-circle-bold" className="w-4 h-4" />
                        </div>
                    </div>
                    <p className="mt-2 text-2xl font-extrabold text-emerald-600">{displayStats.resolved}</p>
                </div>

                <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-blue-600">Sedang Diproses</span>
                        <div className="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                            <Icon icon="ph:gear-six-bold" className="w-4 h-4" />
                        </div>
                    </div>
                    <p className="mt-2 text-2xl font-extrabold text-blue-600">{displayStats.in_progress}</p>
                </div>

                <div className="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold text-indigo-600">Lengkap Foto Before/After</span>
                        <div className="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                            <Icon icon="ph:camera-bold" className="w-4 h-4" />
                        </div>
                    </div>
                    <p className="mt-2 text-2xl font-extrabold text-indigo-600">{displayStats.with_photos}</p>
                </div>
            </div>

            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 mb-5">
                <div className="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3.5 border-b border-slate-100">
                    <div className="flex items-center gap-2">
                        <Icon icon="ph:funnel-bold" className="w-4 h-4 text-brand-600" />
                        <span className="text-xs font-bold text-slate-800">Filter Laporan</span>
                        {hasActiveFilters && (
                            <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-brand-50 text-brand-700 border border-brand-200/70">
                                {activeFilterCount} filter aktif
                            </span>
                        )}
                    </div>

                    {hasActiveFilters && (
                        <button
                            type="button"
                            onClick={resetFilters}
                            className="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50 rounded-lg border border-rose-200 transition"
                        >
                            <Icon icon="ph:arrow-counter-clockwise-bold" className="w-3.5 h-3.5" />
                            <span>Reset Filter</span>
                        </button>
                    )}
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-3">
                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Kategori</label>
                        <select
                            value={categoryFilter}
                            onChange={(e) => setCategoryFilter(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        >
                            <option value="">Semua Kategori</option>
                            {uniqueCategories.map((c) => (
                                <option key={c} value={c}>
                                    {c}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Unit</label>
                        <select
                            value={unitFilter}
                            onChange={(e) => handleUnitChange(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        >
                            <option value="">Semua Unit</option>
                            {uniqueUnits.map((u) => (
                                <option key={u} value={u}>
                                    {u}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Sub Unit</label>
                        <select
                            value={subUnitFilter}
                            onChange={(e) => setSubUnitFilter(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        >
                            <option value="">Semua Sub Unit</option>
                            {uniqueSubUnits.map((su) => (
                                <option key={su} value={su}>
                                    {su}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Teknisi / Petugas</label>
                        <select
                            value={technicianFilter}
                            onChange={(e) => setTechnicianFilter(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        >
                            <option value="">Semua Teknisi</option>
                            <option value="unassigned">Belum Ada Teknisi</option>
                            {technicianOptions.map((tech) => (
                                <option key={tech.id} value={tech.id}>
                                    {tech.name} ({tech.role === 'teknisi' ? 'Teknisi' : 'Admin'})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Status</label>
                        <select
                            value={selectedStatus}
                            onChange={(e) => setSelectedStatus(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        >
                            <option value="all">Semua Status</option>
                            <option value="open">Menunggu</option>
                            <option value="in_progress">Diproses</option>
                            <option value="resolved">Selesai</option>
                            <option value="closed">Ditutup</option>
                        </select>
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Dari Tanggal</label>
                        <input
                            type="date"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        />
                    </div>

                    <div>
                        <label className="block text-[11px] font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                        <input
                            type="date"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                            className="w-full py-1.5 px-2.5 bg-white rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:border-brand-500 focus:ring-brand-500 shadow-2xs"
                        />
                    </div>
                </div>
            </div>

            <DataTable
                columns={columns}
                data={filteredLogs}
                searchPlaceholder="Cari nomor tiket, pembuat tiket, petugas, atau catatan penyelesaian..."
                defaultSort={{ key: 'ticket_number', direction: 'desc' }}
                emptyMessage="Tidak ada data laporan tiket yang sesuai dengan filter."
            />

            {detailLog && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
                    <div className="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-2xl overflow-hidden max-h-[90vh] flex flex-col">
                        <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70 shrink-0">
                            <div className="flex items-center gap-2">
                                <Icon icon="ph:clipboard-text-bold" className="w-5 h-5 text-brand-600" />
                                <h3 className="text-sm font-extrabold text-slate-900">Rincian Laporan Tiket</h3>
                            </div>
                            <button
                                type="button"
                                onClick={() => setDetailLog(null)}
                                className="p-1 text-slate-400 hover:text-slate-700 rounded-lg"
                            >
                                <Icon icon="ph:x-bold" className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="p-5 space-y-4 text-xs overflow-y-auto">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="font-mono text-xs font-bold text-brand-700 bg-brand-50 px-2.5 py-1 rounded-lg border border-brand-200/60">
                                    {detailLog.ticket_number}
                                </span>
                                {renderStatusBadge(detailLog.status, detailLog.status_label)}
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200/70">
                                <div>
                                    <p className="text-[10px] font-bold uppercase text-slate-400">Pembuat Tiket</p>
                                    <p className="font-bold text-slate-900 mt-0.5">{detailLog.reporter_name}</p>
                                    <p className="text-[11px] text-slate-500">
                                        {detailLog.ticket_unit}
                                        {detailLog.ticket_sub_unit !== '-' ? ` • ${detailLog.ticket_sub_unit}` : ''}
                                    </p>
                                    <p className="text-[10px] text-slate-400 mt-1">Dibuat: {detailLog.created_at}</p>
                                </div>
                                <div>
                                    <p className="text-[10px] font-bold uppercase text-slate-400">Petugas Penanganan &amp; Penyelesaian</p>
                                    <p className="font-bold text-slate-900 mt-0.5">
                                        {detailLog.resolved_by?.name || detailLog.assigned_to?.name || 'Belum ditugaskan'}
                                    </p>
                                    {detailLog.assigned_to && detailLog.resolved_by && detailLog.assigned_to.name !== detailLog.resolved_by.name && (
                                        <p className="text-[11px] text-slate-500">Ditugaskan ke: {detailLog.assigned_to.name}</p>
                                    )}
                                    <p className="text-[10px] text-slate-400 mt-1">Selesai: {detailLog.resolved_at || '-'}</p>
                                </div>
                            </div>

                            <div>
                                <p className="text-[10px] font-bold uppercase text-slate-400 mb-1">Judul Masalah &amp; Deskripsi</p>
                                <div className="p-3 bg-slate-50 rounded-xl border border-slate-200/70">
                                    <p className="font-bold text-slate-900">{detailLog.ticket_subject}</p>
                                    <p className="mt-1 text-slate-700 whitespace-pre-wrap leading-relaxed">{detailLog.description}</p>
                                </div>
                            </div>

                            <div>
                                <p className="text-[10px] font-bold uppercase text-slate-400 mb-1">Catatan Penyelesaian</p>
                                <div className="p-3 bg-emerald-50/50 rounded-xl border border-emerald-200/70 text-slate-800 whitespace-pre-wrap leading-relaxed">
                                    {detailLog.resolution_note !== '-' ? detailLog.resolution_note : 'Belum ada catatan penyelesaian.'}
                                </div>
                            </div>

                            <div>
                                <p className="text-[10px] font-bold uppercase text-slate-400 mb-1.5">Dokumentasi Foto Before &amp; After</p>
                                {(detailLog.before_photo || detailLog.after_photo) ? (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {detailLog.before_photo && (
                                            <a
                                                href={detailLog.before_photo}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="block rounded-xl overflow-hidden border border-slate-200 bg-white hover:border-brand-400 transition"
                                            >
                                                <div className="px-2.5 py-1.5 bg-slate-100 text-[10px] font-bold text-slate-700">Foto Before</div>
                                                <img src={detailLog.before_photo} alt="Foto Before" className="w-full h-40 object-cover" />
                                            </a>
                                        )}
                                        {detailLog.after_photo && (
                                            <a
                                                href={detailLog.after_photo}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="block rounded-xl overflow-hidden border border-emerald-200 bg-white hover:border-emerald-400 transition"
                                            >
                                                <div className="px-2.5 py-1.5 bg-emerald-50 text-[10px] font-bold text-emerald-700">Foto After</div>
                                                <img src={detailLog.after_photo} alt="Foto After" className="w-full h-40 object-cover" />
                                            </a>
                                        )}
                                    </div>
                                ) : (
                                    <p className="text-slate-400 italic">Belum ada foto Before &amp; After.</p>
                                )}
                            </div>
                        </div>

                        <div className="px-5 py-3 bg-slate-50/70 border-t border-slate-100 flex items-center justify-end gap-2 shrink-0">
                            <Link
                                href={`/admin/dashboard?search=${encodeURIComponent(detailLog.ticket_number)}`}
                                className="px-3.5 py-2 rounded-xl text-xs font-bold bg-brand-600 hover:bg-brand-700 text-white transition"
                            >
                                Buka di Dashboard
                            </Link>
                            <button
                                type="button"
                                onClick={() => setDetailLog(null)}
                                className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
