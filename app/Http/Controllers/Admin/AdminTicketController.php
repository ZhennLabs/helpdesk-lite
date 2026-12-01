<?php

namespace App\Http\Controllers\Admin;

use App\Events\TicketMessageSent;
use App\Events\TicketUpdated;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketMessage;
use App\Models\TicketUrgency;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\SimpleExcel\SimpleExcelWriter;

class AdminTicketController extends Controller
{

    public function index(Request $request): Response
    {
        $query = Ticket::with([
            'category:id,name,icon,description',
            'urgency:id,name,color,level,sla_hours',
            'assignedTo:id,name,role,avatar_url',
            'resolvedBy:id,name,role,avatar_url',
            'messages' => function ($q) {
                $q->with('user:id,name,role,avatar_url')->orderBy('created_at', 'asc');
            },
        ])->latest('created_at');

        $currentUser = Auth::user();

        if ($request->filled('status')) {
            if ($request->status === 'resolved') {
                $query->whereIn('status', ['resolved', 'closed']);
            } elseif ($request->status === 'history') {

            } elseif ($request->status === 'sla_urgent') {
                $query->whereIn('status', ['open', 'in_progress']);
            } elseif ($request->status === 'unassigned') {
                $query->whereIn('status', ['open', 'in_progress'])->whereNull('assigned_to');
            } elseif ($request->status === 'mine') {
                $query->whereIn('status', ['open', 'in_progress'])->where('assigned_to', $currentUser->id);
            } elseif (in_array($request->status, ['open', 'in_progress', 'closed'])) {
                $query->where('status', $request->status);
            } else {
                $query->whereIn('status', ['open', 'in_progress']);
            }
        } else {

            $query->whereIn('status', ['open', 'in_progress']);
        }

        // Teknisi hanya melihat tiket yang ditugaskan/diselesaikan oleh dirinya,
        // atau tiket yang masih belum selesai & belum memiliki teknisi agar bisa diambil mandiri.
        if ($currentUser && $currentUser->isTeknisi()) {
            $query->where(function ($q) use ($currentUser) {
                $q->where('assigned_to', $currentUser->id)
                  ->orWhere('resolved_by', $currentUser->id)
                  ->orWhere(function ($unassigned) {
                      $unassigned->whereNull('assigned_to')
                                 ->whereIn('status', ['open', 'in_progress']);
                  });
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('urgency_id')) {
            $query->where('urgency_id', $request->urgency_id);
        }

        if ($request->filled('unit')) {
            $query->where('reporter_unit', $request->unit);
        }

        if ($request->filled('search')) {
            $search = addcslashes($request->search, '%_\\');
            $query->where(function ($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('subject', 'like', "%{$search}%")
                  ->orWhere('reporter_name', 'like', "%{$search}%")
                  ->orWhere('reporter_unit', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $tickets = $query->get()->map(function ($t) {
            $lastMsg = $t->messages->last();
            return [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'subject' => $t->subject,
                'description' => $t->description,
                'status' => $t->status,
                'category' => $t->category ? [
                    'id' => $t->category->id,
                    'name' => $t->category->name,
                    'icon' => $t->category->icon,
                ] : null,
                'urgency' => $t->urgency ? [
                    'id' => $t->urgency->id,
                    'name' => $t->urgency->name,
                    'color' => $t->urgency->color,
                    'level' => $t->urgency->level,
                    'sla_hours' => $t->urgency->sla_hours,
                ] : null,
                'sla' => $t->getSlaInfo(),
                'assigned_to' => $t->assignedTo ? [
                    'id' => $t->assignedTo->id,
                    'name' => $t->assignedTo->name,
                    'role' => $t->assignedTo->role,
                    'avatar_url' => $t->assignedTo->avatar_url,
                ] : null,
                'resolved_by' => $t->resolvedBy ? [
                    'id' => $t->resolvedBy->id,
                    'name' => $t->resolvedBy->name,
                    'role' => $t->resolvedBy->role,
                    'avatar_url' => $t->resolvedBy->avatar_url,
                ] : null,
                'reporter' => [
                    'name' => $t->reporter_name,
                    'email' => $t->reporter_email,
                    'unit' => $t->reporter_unit ?: '-',
                    'sub_unit' => $t->reporter_sub_unit ?: '-',
                ],
                'attachments' => is_array($t->attachments) ? $t->attachments : [],
                'before_photo' => $t->before_photo,
                'after_photo' => $t->after_photo,
                'created_at' => $t->created_at->translatedFormat('d M Y, H:i'),
                'created_at_human' => $t->created_at->diffForHumans(),
                'updated_at_human' => $t->updated_at->diffForHumans(),
                'resolved_at' => $t->resolved_at?->translatedFormat('d M Y, H:i'),
                'last_message' => $lastMsg ? [
                    'message' => $lastMsg->message,
                    'sender' => $lastMsg->user ? $lastMsg->user->name : 'System',
                    'time' => $lastMsg->created_at->diffForHumans(),
                ] : null,
                'messages' => $t->messages->map(fn ($m) => [
                    'id' => $m->id,
                    'user_id' => $m->user_id,
                    'user_name' => $m->user ? $m->user->name : 'Petugas',
                    'user_role' => $m->user ? $m->user->role : 'admin',
                    'avatar_url' => $m->user ? $m->user->avatar_url : null,
                    'message' => $m->message,
                    'attachments' => is_array($m->attachments) ? $m->attachments : [],
                    'time' => $m->created_at->translatedFormat('d M Y, H:i'),
                    'is_me' => $m->user_id === Auth::id(),
                ]),
            ];
        });

        if ($request->status === 'sla_urgent') {
            $tickets = $tickets->filter(function ($t) {
                return !empty($t['sla']['is_near_deadline']) || !empty($t['sla']['is_overdue']);
            })->values();
        }

        $statsRow = Ticket::selectRaw("
            count(*) as total,
            sum(case when status = 'open' then 1 else 0 end) as open_count,
            sum(case when status = 'in_progress' then 1 else 0 end) as in_progress_count,
            sum(case when status in ('resolved', 'closed') then 1 else 0 end) as resolved_count
        ")->first();

        $activeTicketsForSla = Ticket::whereIn('status', ['open', 'in_progress'])
            ->select(['id', 'status', 'urgency_id', 'created_at', 'resolved_at'])
            ->with('urgency:id,name,color,level,sla_hours')
            ->get();

        $slaUrgentCount = 0;
        foreach ($activeTicketsForSla as $at) {
            $sla = $at->getSlaInfo();
            if ($sla['is_near_deadline'] || $sla['is_overdue']) {
                $slaUrgentCount++;
            }
        }

        $stats = [
            'total' => (int) ($statsRow->total ?? 0),
            'open' => (int) ($statsRow->open_count ?? 0),
            'in_progress' => (int) ($statsRow->in_progress_count ?? 0),
            'resolved' => (int) ($statsRow->resolved_count ?? 0),
            'sla_urgent' => $slaUrgentCount,
        ];

        $categories = Cache::remember('active_ticket_categories_v3', 60, fn () =>
            TicketCategory::where('is_active', true)->orderBy('order_index')->get(['id', 'name', 'icon'])->toArray()
        );
        $urgencies = Cache::remember('active_ticket_urgencies_v3', 60, fn () =>
            TicketUrgency::where('is_active', true)->orderBy('order_index')->get(['id', 'name', 'color', 'level', 'sla_hours'])->toArray()
        );
        $units = Cache::remember('all_ticket_units_v3', 60, fn () =>
            Ticket::distinct()->whereNotNull('reporter_unit')->where('reporter_unit', '!=', '')->orderBy('reporter_unit')->pluck('reporter_unit')->toArray()
        );
        $admins = Cache::remember('active_admins_list_v3', 60, fn () =>
            User::whereIn('role', ['admin', 'teknisi'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role', 'avatar_url'])->toArray()
        );
        $masterUnits = Cache::remember('active_units_tree_v3', 60, fn () =>
            Unit::with(['subUnits' => fn ($q) => $q->where('is_active', true)->orderBy('name', 'asc')])
                ->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name', 'source'])->toArray()
        );

        // data grafik bulanan & distribusi kategori
        $selectedYear = (int) ($request->input('year') ?: now()->year);
        $yearTickets = Ticket::whereYear('created_at', $selectedYear)
            ->get(['id', 'status', 'created_at', 'resolved_at']);

        $monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthlyChart = [];
        for ($m = 1; $m <= 12; $m++) {
            $masuk = $yearTickets->filter(fn ($t) => $t->created_at && (int) $t->created_at->month === $m)->count();
            $selesai = $yearTickets->filter(function ($t) use ($m) {
                if (!in_array($t->status, ['resolved', 'closed'], true)) {
                    return false;
                }
                $refDate = $t->resolved_at ?: $t->created_at;
                return $refDate && (int) $refDate->month === $m;
            })->count();

            $monthlyChart[] = [
                'month' => $monthNames[$m - 1],
                'masuk' => $masuk,
                'selesai' => $selesai,
            ];
        }

        $categoryDistribution = TicketCategory::where('is_active', true)
            ->withCount('tickets')
            ->orderByDesc('tickets_count')
            ->get(['id', 'name'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'count' => (int) $c->tickets_count,
            ])
            ->values()
            ->all();

        $availableYears = Ticket::selectRaw('YEAR(created_at) as yr')
            ->distinct()
            ->pluck('yr')
            ->filter()
            ->map(fn ($y) => (int) $y)
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return Inertia::render('Helpdesk/Admin/Dashboard', [
            'tickets' => $tickets->values()->all(),
            'stats' => $stats,
            'categories' => is_array($categories) ? $categories : [],
            'urgencies' => is_array($urgencies) ? $urgencies : [],
            'units' => is_array($units) ? $units : [],
            'master_units' => is_array($masterUnits) ? $masterUnits : [],
            'admins' => is_array($admins) ? $admins : [],
            'technicians' => is_array($admins) ? $admins : [],
            'monthly_chart' => $monthlyChart,
            'category_distribution' => $categoryDistribution,
            'available_years' => $availableYears,
            'selected_year' => $selectedYear,
            'filters' => $request->only(['status', 'category_id', 'urgency_id', 'unit', 'search', 'year']),
        ]);
    }

    // siapkan data laporan penanganan tiket (bukan seluruh log chat)
    private function buildLogsData(): array
    {
        $tickets = Ticket::with([
            'category:id,name',
            'urgency:id,name,color',
            'assignedTo:id,name,role,avatar_url',
            'resolvedBy:id,name,role,avatar_url',
            'messages' => function ($q) {
                $q->with('user:id,name,role')->orderBy('created_at', 'desc');
            },
        ])->latest('created_at')->take(500)->get();

        $resolvedCount = 0;
        $inProgressCount = 0;
        $withPhotosCount = 0;

        $statusLabels = [
            'open' => 'Menunggu',
            'in_progress' => 'Diproses',
            'resolved' => 'Selesai',
            'closed' => 'Ditutup',
        ];

        $logs = $tickets->map(function ($t) use (&$resolvedCount, &$inProgressCount, &$withPhotosCount, $statusLabels) {
            if (in_array($t->status, ['resolved', 'closed'], true)) {
                $resolvedCount++;
            } elseif ($t->status === 'in_progress') {
                $inProgressCount++;
            }

            if ($t->before_photo && $t->after_photo) {
                $withPhotosCount++;
            }

            // Ambil catatan penyelesaian/update status terbaru, atau tanggapan terakhir dari admin/teknisi
            $statusMsg = $t->messages->first(fn ($m) => str_starts_with((string) $m->message, '[Update Status:'));
            $staffMsg = $t->messages->first(fn ($m) => $m->user && in_array($m->user->role, ['admin', 'teknisi'], true) && !str_starts_with((string) $m->message, '[Penugasan Petugas]'));
            $chosenMsg = $statusMsg ?: $staffMsg;
            $resolutionNote = $chosenMsg
                ? trim(preg_replace('/^\[Update Status:[^\]]+\]\s*/', '', (string) $chosenMsg->message))
                : '-';

            $handler = $t->resolvedBy ?: $t->assignedTo;

            return [
                'id' => $t->id,
                'ticket_number' => $t->ticket_number,
                'ticket_subject' => $t->subject,
                'description' => $t->description,
                'status' => $t->status,
                'status_label' => $statusLabels[$t->status] ?? $t->status,
                'category' => $t->category ? ['name' => $t->category->name] : null,
                'urgency' => $t->urgency ? ['name' => $t->urgency->name, 'color' => $t->urgency->color] : null,
                'reporter_name' => $t->reporter_name ?: '-',
                'ticket_unit' => $t->reporter_unit ?: '-',
                'ticket_sub_unit' => $t->reporter_sub_unit ?: '-',
                'assigned_to' => $t->assignedTo ? [
                    'id' => $t->assignedTo->id,
                    'name' => $t->assignedTo->name,
                    'role' => $t->assignedTo->role,
                    'avatar_url' => $t->assignedTo->avatar_url,
                ] : null,
                'resolved_by' => $t->resolvedBy ? [
                    'id' => $t->resolvedBy->id,
                    'name' => $t->resolvedBy->name,
                    'role' => $t->resolvedBy->role,
                    'avatar_url' => $t->resolvedBy->avatar_url,
                ] : null,
                'handler' => $handler ? [
                    'id' => $handler->id,
                    'name' => $handler->name,
                    'role' => $handler->role,
                    'avatar_url' => $handler->avatar_url,
                ] : null,
                'resolution_note' => $resolutionNote !== '' ? $resolutionNote : '-',
                'before_photo' => $t->before_photo,
                'after_photo' => $t->after_photo,
                'created_at' => $t->created_at?->translatedFormat('d M Y, H:i') ?? '-',
                'created_date' => $t->created_at?->format('Y-m-d') ?? '',
                'created_at_human' => $t->created_at?->diffForHumans() ?? '-',
                'resolved_at' => $t->resolved_at?->translatedFormat('d M Y, H:i') ?? ($t->closed_at?->translatedFormat('d M Y, H:i') ?? '-'),
            ];
        })->values();

        return [
            'logs' => $logs,
            'stats' => [
                'total' => $logs->count(),
                'resolved' => $resolvedCount,
                'in_progress' => $inProgressCount,
                'with_photos' => $withPhotosCount,
            ],
        ];
    }

    public function logs(Request $request): Response
    {
        $data = $this->buildLogsData();

        $categories = Cache::remember('active_ticket_categories_v3', 60, fn () =>
            TicketCategory::where('is_active', true)->orderBy('order_index')->get(['id', 'name', 'icon'])->toArray()
        );
        $masterUnits = Cache::remember('active_units_tree_v3', 60, fn () =>
            Unit::with(['subUnits' => fn ($q) => $q->where('is_active', true)->orderBy('name', 'asc')])
                ->where('is_active', true)->orderBy('name', 'asc')->get(['id', 'name', 'source'])->toArray()
        );
        $technicians = Cache::remember('active_admins_list_v3', 60, fn () =>
            User::whereIn('role', ['admin', 'teknisi'])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role', 'avatar_url'])->toArray()
        );

        return Inertia::render('Admin/Logs', [
            'logs' => $data['logs'],
            'stats' => $data['stats'],
            'categories' => is_array($categories) ? $categories : [],
            'master_units' => is_array($masterUnits) ? $masterUnits : [],
            'technicians' => is_array($technicians) ? $technicians : [],
            'filters' => $request->only(['status', 'category', 'unit', 'sub_unit', 'technician', 'date_from', 'date_to']),
        ]);
    }

    public function exportLogs(Request $request)
    {
        $logs = $this->buildLogsData()['logs'];

        $filtered = $logs->filter(function ($row) use ($request) {
            if ($request->filled('status') && $request->status !== 'all' && $row['status'] !== $request->status) {
                return false;
            }
            if ($request->filled('unit') && $row['ticket_unit'] !== $request->unit) {
                return false;
            }
            if ($request->filled('sub_unit') && $row['ticket_sub_unit'] !== $request->sub_unit) {
                return false;
            }
            if ($request->filled('category') && ($row['category']['name'] ?? '') !== $request->category) {
                return false;
            }
            if ($request->filled('technician')) {
                if ($request->technician === 'unassigned') {
                    if ($row['handler'] !== null) {
                        return false;
                    }
                } else {
                    $techId = (string) $request->technician;
                    $assignedId = (string) ($row['assigned_to']['id'] ?? '');
                    $resolvedId = (string) ($row['resolved_by']['id'] ?? '');
                    if ($assignedId !== $techId && $resolvedId !== $techId) {
                        return false;
                    }
                }
            }
            if ($request->filled('role')) {
                if ($request->role === 'unassigned') {
                    if ($row['handler'] !== null) {
                        return false;
                    }
                } elseif (($row['handler']['role'] ?? '') !== $request->role) {
                    return false;
                }
            }
            if ($request->filled('date_from') && $row['created_date'] < $request->date_from) {
                return false;
            }
            if ($request->filled('date_to') && $row['created_date'] > $request->date_to) {
                return false;
            }
            return true;
        });

        $writer = SimpleExcelWriter::streamDownload('laporan-tiket-' . now()->format('Y-m-d') . '.xlsx');

        foreach ($filtered as $row) {
            $writer->addRow([
                'No. Tiket' => $row['ticket_number'],
                'Tanggal Buat' => $row['created_at'],
                'Pembuat Tiket' => $row['reporter_name'],
                'Unit Kerja' => $row['ticket_unit'],
                'Sub Unit' => $row['ticket_sub_unit'],
                'Kategori' => $row['category']['name'] ?? '-',
                'Judul Masalah' => $row['ticket_subject'],
                'Status' => $row['status_label'],
                'Ditugaskan Kepada' => $row['assigned_to']['name'] ?? '-',
                'Diselesaikan Oleh' => $row['resolved_by']['name'] ?? '-',
                'Tanggal Selesai' => $row['resolved_at'],
                'Catatan Penyelesaian' => $row['resolution_note'],
                'Foto Before' => $row['before_photo'] ? url($row['before_photo']) : '-',
                'Foto After' => $row['after_photo'] ? url($row['after_photo']) : '-',
            ]);
        }

        return $writer->toBrowser();
    }

    private function storeStatusPhoto(\Illuminate\Http\UploadedFile $file, string $prefix): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = $prefix . '_' . time() . '_' . substr(uniqid(), -5) . '.' . $ext;
        $file->storeAs('tickets', $filename, 'public');
        return '/storage/tickets/' . $filename;
    }

    public function claim(Request $request, Ticket $ticket): RedirectResponse
    {
        $user = Auth::user();

        $result = DB::transaction(function () use ($ticket, $user) {
            $lockedTicket = Ticket::with('assignedTo:id,name')
                ->where('id', $ticket->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedTicket) {
                return ['type' => 'error', 'message' => 'Tiket tidak ditemukan.'];
            }

            if (in_array($lockedTicket->status, ['resolved', 'closed'], true)) {
                return ['type' => 'error', 'message' => 'Tiket yang sudah selesai tidak dapat diambil.'];
            }

            if ($lockedTicket->assigned_to !== null) {
                if ((int) $lockedTicket->assigned_to === (int) $user->id) {
                    return ['type' => 'success', 'message' => "Tiket {$lockedTicket->ticket_number} sudah berada dalam penanganan Anda."];
                }

                $assigneeName = $lockedTicket->assignedTo?->name ?? 'petugas lain';
                return ['type' => 'error', 'message' => "Tiket {$lockedTicket->ticket_number} sudah diambil oleh {$assigneeName}."];
            }

            $updateData = [
                'assigned_to' => $user->id,
            ];

            if ($lockedTicket->status === 'open') {
                $updateData['status'] = 'in_progress';
            }

            $lockedTicket->update($updateData);

            $roleText = $user->role === 'teknisi' ? 'Teknisi' : 'Administrator';
            TicketMessage::create([
                'ticket_id' => $lockedTicket->id,
                'user_id' => $user->id,
                'message' => "[Penugasan Petugas] Tiket diambil mandiri oleh: {$user->name} ({$roleText})",
                'is_internal' => false,
            ]);

            return [
                'type' => 'success',
                'message' => "Tiket {$lockedTicket->ticket_number} berhasil diambil dan sekarang dalam penanganan Anda.",
                'ticket' => $lockedTicket->fresh(),
            ];
        });

        if (($result['type'] ?? 'error') !== 'success') {
            return redirect()->back()->with('error', $result['message']);
        }

        Cache::forget('admin_sla_alerts_summary');

        if (!empty($result['ticket'])) {
            broadcast(new TicketUpdated(
                $result['ticket'],
                'claimed',
                "Tiket {$result['ticket']->ticket_number} diambil mandiri oleh {$user->name}",
                $user
            ));
        }

        return redirect()->back()->with('success', $result['message']);
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $currentUser = Auth::user();

        if ($currentUser && $currentUser->isTeknisi()) {
            if ($ticket->assigned_to === null) {
                return redirect()->back()->with('error', 'Silakan ambil tiket ini secara mandiri terlebih dahulu sebelum memperbarui status.');
            }

            if ((int) $ticket->assigned_to !== (int) $currentUser->id) {
                return redirect()->back()->with('error', 'Anda tidak dapat memperbarui status tiket yang sedang ditangani petugas lain.');
            }
        }

        $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
            'assigned_to' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('role', ['admin', 'teknisi'])),
            ],
            'admin_note' => 'nullable|string',
            'note' => 'nullable|string',
            'before_photo' => [
                $ticket->before_photo ? 'nullable' : 'required',
                'image',
                'mimes:jpeg,jpg,png,gif,webp',
                'max:10240',
            ],
            'after_photo' => [
                $ticket->after_photo ? 'nullable' : 'required',
                'image',
                'mimes:jpeg,jpg,png,gif,webp',
                'max:10240',
            ],
        ], [
            'assigned_to.required' => 'Teknisi / Petugas wajib dipilih saat memperbarui status.',
            'assigned_to.exists' => 'Teknisi / Petugas yang dipilih tidak valid.',
            'before_photo.required' => 'Foto Before wajib diunggah saat mengubah status.',
            'after_photo.required' => 'Foto After wajib diunggah saat mengubah status.',
            'before_photo.image' => 'Foto Before harus berupa file gambar (JPG, PNG, GIF, WEBP).',
            'after_photo.image' => 'Foto After harus berupa file gambar (JPG, PNG, GIF, WEBP).',
        ]);

        $oldStatus = $ticket->status;
        $newStatus = $request->status;
        $oldAssignedTo = $ticket->assigned_to;

        $assignedToId = ($currentUser && $currentUser->isTeknisi())
            ? (int) $currentUser->id
            : (int) $request->assigned_to;

        $updateData = [
            'status' => $newStatus,
            'assigned_to' => $assignedToId,
        ];

        if ($request->hasFile('before_photo')) {
            $updateData['before_photo'] = $this->storeStatusPhoto($request->file('before_photo'), 'before');
        }

        if ($request->hasFile('after_photo')) {
            $updateData['after_photo'] = $this->storeStatusPhoto($request->file('after_photo'), 'after');
        }

        if ($newStatus === 'resolved' && !$ticket->resolved_at) {
            $updateData['resolved_at'] = now();
            $updateData['resolved_by'] = Auth::id();
        }

        if ($newStatus === 'closed' && !$ticket->closed_at) {
            $updateData['closed_at'] = now();
        }

        $ticket->update($updateData);

        if ($assignedToId !== (int) $oldAssignedTo) {
            $assignee = User::find($assignedToId);
            if ($assignee) {
                $roleText = $assignee->role === 'teknisi' ? 'Teknisi' : 'Administrator';
                TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'user_id' => Auth::id(),
                    'message' => "[Penugasan Petugas] Tiket ditugaskan kepada: {$assignee->name} ({$roleText})",
                    'is_internal' => false,
                ]);
            }
        }

        $statusNote = trim((string) ($request->input('admin_note') ?: $request->input('note', '')));
        if ($statusNote !== '') {
            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => Auth::id(),
                'message' => '[Update Status: ' . strtoupper($newStatus) . '] ' . $statusNote,
                'is_internal' => false,
            ]);
        }

        Cache::forget('admin_sla_alerts_summary');

        broadcast(new TicketUpdated(
            $ticket,
            'status_changed',
            "Status tiket {$ticket->ticket_number} diubah menjadi: " . strtoupper($newStatus),
            Auth::user()
        ));

        return redirect()->back()->with('success', "Status tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $currentUser = Auth::user();
        if ($currentUser && $currentUser->isTeknisi() && $ticket->assigned_to !== null && (int) $ticket->assigned_to !== (int) $currentUser->id) {
            return redirect()->back()->with('error', 'Anda tidak dapat menanggapi tiket yang sedang ditangani petugas lain.');
        }

        $request->validate([
            'message' => 'required|string',
            'attachments.*' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp,pdf,doc,docx,xls,xlsx,zip|max:10240',
        ]);

        $attachments = [];
        if ($request->hasFile('attachments')) {
            $blockedExtensions = ['php', 'phtml', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'html', 'htm'];

            foreach ($request->file('attachments') as $file) {
                $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
                if (in_array($ext, $blockedExtensions, true)) {
                    continue;
                }

                $cleanName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
                $cleanName = trim(preg_replace('/_+/', '_', $cleanName), '_');
                $filename = time() . '_' . substr(uniqid(), -4) . '_' . ($cleanName ?: 'lampiran') . '.' . $ext;

                $file->storeAs('attachments', $filename, 'public');
                $attachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'url' => '/storage/attachments/' . $filename,
                    'size' => $file->getSize(),
                    'type' => $ext,
                ];
            }
        }

        $msg = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => Auth::id(),
            'message' => $request->message,
            'attachments' => !empty($attachments) ? $attachments : null,
        ]);

        if ($ticket->status === 'open') {
            $ticket->update(['status' => 'in_progress']);
        } else {
            $ticket->touch();
        }

        broadcast(new TicketMessageSent($ticket, $msg));
        broadcast(new TicketUpdated(
            $ticket,
            'admin_reply',
            "Petugas membalas tiket {$ticket->ticket_number}",
            Auth::user()
        ));

        return redirect()->back()->with('success', 'Balasan berhasil dikirim.');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $request->validate([
            'subject' => 'required|string|max:255',
            'category_id' => ['required', Rule::exists('ticket_categories', 'id')->where('is_active', true)],
            'urgency_id' => ['required', Rule::exists('ticket_urgencies', 'id')->where('is_active', true)],
            'unit' => 'nullable|string|max:100',
            'sub_unit' => 'nullable|string|max:100',
            'description' => 'required|string',
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'nullable|file|mimes:jpeg,jpg,png,gif,webp,pdf,doc,docx,xls,xlsx,zip|max:10240',
        ]);

        $attachments = [];
        if ($request->hasFile('attachments')) {
            $blockedExtensions = ['php', 'phtml', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'html', 'htm'];

            foreach ($request->file('attachments') as $file) {
                $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
                if (in_array($ext, $blockedExtensions, true)) {
                    continue;
                }

                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $cleanName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $originalName);
                $cleanName = trim(preg_replace('/_+/', '_', $cleanName), '_');
                $filename = time() . '_' . substr(uniqid(), -4) . '_' . ($cleanName ?: 'lampiran') . '.' . $ext;

                $file->storeAs('attachments', $filename, 'public');
                $attachments[] = [
                    'name' => $file->getClientOriginalName(),
                    'url' => '/storage/attachments/' . $filename,
                    'size' => $file->getSize(),
                    'type' => $ext,
                ];
            }
        }

        $reporterUnit = $request->filled('unit') ? trim($request->unit) : ($user->unit ?: '-');
        $reporterSubUnit = $request->filled('sub_unit') ? trim($request->sub_unit) : ($user->sub_unit ?: '-');

        $ticket = Ticket::create([
            'ticket_number' => Ticket::generateTicketNumber(),
            'user_id' => $user->id,
            'reporter_name' => $user->name,
            'reporter_email' => $user->email,
            'reporter_unit' => $reporterUnit,
            'reporter_sub_unit' => $reporterSubUnit,
            'category_id' => $request->category_id,
            'urgency_id' => $request->urgency_id,
            'subject' => $request->subject,
            'description' => $request->description,
            'attachments' => !empty($attachments) ? $attachments : null,
            'status' => 'open',
        ]);

        $initialMsg = TicketMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'message' => $request->description,
            'attachments' => !empty($attachments) ? $attachments : null,
        ]);

        Cache::forget('admin_sla_alerts_summary');
        Cache::forget('all_ticket_units_v3');

        broadcast(new TicketUpdated($ticket, 'created', "Tiket baru diajukan: {$ticket->ticket_number} - {$ticket->subject}", $user));
        broadcast(new TicketMessageSent($ticket, $initialMsg));

        return redirect()->back()->with('success', 'Tiket ' . $ticket->ticket_number . ' berhasil dibuat!');
    }
}

