<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Announcement;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Point;
use App\Models\Post;
use App\Models\ProposalDraft;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;

class MobileCvuController extends Controller
{
    public function session(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'csrf' => $request->session()->token(),
            'signed_in' => $user !== null,
            'email_verified' => $user?->hasVerifiedEmail() ?? false,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $xp = (int) Point::where('user_id', $user->id)->sum('amount');
        /** @var \App\Models\Organization|null $organization */
        $organization = $user->organization;

        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'student_id' => $user->student_id,
            'username' => $user->username,
            'course' => $user->course,
            'year_level' => $user->year_level,
            'role' => $user->role,
            'account_type' => $user->account_type,
            'organization' => $organization?->name,
            'organization_description' => $organization?->description,
            'profile_complete' => $user->profile_complete,
            'email_verified' => $user->hasVerifiedEmail(),
            'xp' => $xp,
            'avatar' => $user->avatar ? asset('storage/' . $user->avatar) : null,
            'two_factor' => (bool) $user->two_factor,
            'updated_at' => $user->updated_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:120',
            'phone' => 'nullable|string|max:30',
            'course' => 'nullable|string|max:100',
            'year_level' => 'nullable|string|max:30',
        ]);

        $user->update($validated);
        $user->profile_complete = true;
        $user->save();

        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'student_id' => $user->student_id,
            'username' => $user->username,
            'course' => $user->course,
            'year_level' => $user->year_level,
            'role' => $user->role,
            'account_type' => $user->account_type,
            'organization' => $user->organization?->name,
            'organization_description' => $user->organization?->description,
            'profile_complete' => $user->profile_complete,
            'email_verified' => $user->hasVerifiedEmail(),
            'xp' => (int) Point::where('user_id', $user->id)->sum('amount'),
            'avatar' => $user->avatar ? asset('storage/' . $user->avatar) : null,
            'two_factor' => (bool) $user->two_factor,
            'updated_at' => $user->updated_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);

        $request->validate([
            'avatar' => 'required|image|max:2048',
        ]);

        $user->avatar = $request->file('avatar')->store('avatars', 'public');
        $user->save();

        return response()->json([
            'avatar' => $user->avatar ? asset('storage/' . $user->avatar) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function events(Request $request): JsonResponse
    {
        $events = Event::where('status', 'published')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'description' => $event->description,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at?->toIso8601String(),
                'ends_at' => $event->ends_at?->toIso8601String(),
                'points' => (int) $event->points,
                'capacity' => (int) $event->capacity,
                'type' => $event->type,
                'status' => $event->status,
            ]);

        return response()->json(['events' => $events->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function organizations(Request $request): JsonResponse
    {
        $organizations = Organization::visibleInStudentPortal()
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $org) => [
                'id' => $org->id,
                'name' => $org->name,
                'description' => $org->description,
                'member_count' => $org->members()->count(),
            ]);

        return response()->json(['organizations' => $organizations->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function leaderboard(Request $request): JsonResponse
    {
        $year = $request->input('academic_year');
        $leaders = User::where('account_type', 'student')
            ->select('users.*')
            ->selectSub(Point::selectRaw('COALESCE(SUM(amount),0)')
                ->whereColumn('points.user_id', 'users.id')
                ->when($year, fn ($q) => $q->where('academic_year', $year)), 'xp')
            ->orderByDesc('xp')
            ->limit(50)
            ->get()
            ->map(fn (User $u, int $i) => [
                'rank' => $i + 1,
                'name' => $u->name,
                'xp' => (int) ($u->xp ?? 0),
                'academic_year' => $year,
                'organization' => $u->organization?->name,
                'year_level' => $u->year_level,
            ]);

        return response()->json(['leaders' => $leaders->values(), 'academic_year' => $year])
            ->header('Cache-Control', 'private, no-store');
    }

    public function records(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $confirmed = (bool) $user->values_verified_at;
        $records = $confirmed ? $user->assignments()
            ->whereIn('status', ['active', 'completed'])
            ->with(['attendances' => fn ($query) => $query->where('user_id', $user->id)->latest('time_in'), 'journals', 'feedbackEntries'])
            ->latest('id')->get()->map(fn (Assignment $assignment) => $this->record($assignment)) : [];

        return response()->json([
            'name' => $user->name,
            'student_id_confirmed' => $confirmed,
            'records' => $records,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function record(Assignment $assignment): array
    {
        $approved = (int) $assignment->attendances->where('status', 'approved')->sum('minutes');
        $journals = $assignment->journals->keyBy('module');

        return [
            'id' => $assignment->id,
            'number' => $assignment->record_number,
            'offense' => $assignment->offense,
            'severity' => $assignment->severity,
            'department' => $assignment->department,
            'supervisor' => $assignment->supervisor,
            'status' => $assignment->status,
            'approved_minutes' => $approved,
            'required_minutes' => $assignment->required_minutes,
            'feedback' => $assignment->feedbackEntries->pluck('message')->values(),
            'attendance' => $assignment->attendances->map(fn ($entry) => [
                'id' => $entry->id,
                'time_in' => $entry->time_in?->toIso8601String(),
                'time_out' => $entry->time_out?->toIso8601String(),
                'minutes' => $entry->minutes,
                'status' => $entry->status,
                'review_note' => $entry->review_note,
            ]),
            'modules' => collect($assignment->journalThresholds())->map(function ($threshold, $module) use ($journals, $approved) {
                $journal = $journals->get($module);

                return [
                    'module' => $module,
                    'title' => config('portal.journals.'.$module),
                    'required_minutes' => $threshold,
                    'unlocked' => $approved >= $threshold,
                    'status' => $journal?->status,
                    'answer' => $journal?->answer,
                ];
            })->values(),
        ];
    }

    public function posts(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $organization = $user->organization;
        abort_unless($organization, 404);
        $posts = $organization->posts()->with(['user', 'comments.user'])->latest('id')->get()->map(fn (Post $post) => [
            'id' => $post->id,
            'author' => $post->user->name,
            'text' => $post->body ?? $post->content ?? '',
            'image' => $post->image ? asset('storage/' . $post->image) : null,
            'kudos' => 0,
            'commentCount' => $post->comments->count(),
            'organization' => true,
            'created_at' => $post->created_at?->toIso8601String(),
            'comments' => $post->comments->map(fn (Comment $c) => $c->body ?? $c->content ?? ''),
        ]);

        return response()->json(['posts' => $posts->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function createPost(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $organization = $user->organization;
        abort_unless($organization, 404);

        $validated = $request->validate([
            'body' => 'required|string|max:2000',
            'image' => 'nullable|file|mimes:jpeg,jpg,png,webp|max:5120',
        ]);

        $data=['user_id'=>$user->id,'body'=>$validated['body']];
        if($request->hasFile('image')){
         $path=$request->file('image')->store('posts','public');
         $this->requireCondition($path,422,'The image could not be saved. Please upload it again.');
         $data['image']=$path;
        }
        $post = $organization->posts()->create($data);

        return response()->json([
            'id' => $post->id,
            'author' => $user->name,
            'text' => $post->body,
            'image' => $post->image ? asset('storage/' . $post->image) : null,
            'kudos' => 0,
            'commentCount' => 0,
            'organization' => true,
            'created_at' => $post->created_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function members(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $organization = $user->organization;
        abort_unless($organization, 404);
        $members = $organization->members()->get()->map(fn (User $m) => [
            'name' => $m->name,
            'role' => $m->role,
            'moderator' => in_array($m->id, $organization->moderators ?? []),
        ]);

        return response()->json(['members' => $members->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function proposals(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $proposals = ProposalDraft::where('user_id', $user->id)
            ->latest('id')->get()->map(fn (ProposalDraft $p) => [
                'id' => $p->id,
                'title' => $p->details['title'] ?? 'Organization Proposal',
                'description' => $p->details['description'] ?? '',
                'venue' => $p->details['venue'] ?? '',
                'participants' => $p->details['participants'] ?? '',
                'date' => $p->details['date'] ?? null,
                'status' => $p->details['status'] ?? 'Draft',
                'submitter' => $user->name,
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        return response()->json(['proposals' => $proposals->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function announcements(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $announcements = Announcement::where('unit', 'all')
            ->orWhere(function ($q) use ($user) {
                $q->where('unit', 'leadership')
                    ->whereNotNull('published_at');
            })
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')->get()->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'unit' => $a->unit,
                'published_at' => $a->published_at?->toIso8601String(),
            ]);

        return response()->json(['announcements' => $announcements->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function submitProposal(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'description' => 'required|string|min:10|max:5000',
            'venue' => 'required|string|max:120',
            'starts_at' => 'required|date|after_or_equal:now',
            'ends_at' => 'required|date|after:starts_at',
            'capacity' => 'nullable|integer|min:1|max:1000',
            'points' => 'nullable|integer|min:0|max:1000',
            'documents.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $paths = [];
        foreach ($request->file('documents', []) as $key => $file) {
            $path = $file->store('requests');
            if (!$path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['documents.'.$key => 'The file could not be saved. Please upload it again.']);
            }
            $paths[$key] = ['path' => $path, 'name' => $file->getClientOriginalName()];
        }
        $proposal = DB::transaction(function () use ($user, $validated, $paths) {
            DB::table('users')->where('id', $user->id)->update(['updated_at' => now()]);
            $this->rejectIf(ServiceRequest::where('user_id', $user->id)->where('kind', 'activity')
                ->whereIn('status', ['pending', 'in_review', 'needs_revision', 'unit_approved', 'awaiting_admin'])->exists(),
                422, 'You already have an open activity proposal.');
            $details = [
                'title' => $validated['title'], 'description' => $validated['description'],
                'venue' => $validated['venue'], 'starts_at' => $validated['starts_at'],
                'ends_at' => $validated['ends_at'],
            ];
            if (filled($validated['capacity'])) $details['capacity'] = (int) $validated['capacity'];
            if (filled($validated['points'])) $details['points'] = (int) $validated['points'];
            $details['organization_id'] = $user->organization_id;
            return ServiceRequest::create([
                'user_id' => $user->id,
                'ticket' => 'ACT-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'kind' => 'activity', 'details' => $details, 'files' => $paths,
            ]);
        });
        \App\Support\StaffAlerts::role('slu_head', 'New activity proposal: ' . $proposal->ticket, '/workspace/proposals?review=' . $proposal->id, 'submissions');
        return response()->json([
            'id' => $proposal->id, 'ticket' => $proposal->ticket, 'status' => $proposal->status,
            'created_at' => $proposal->created_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function proposal(Request $request, ServiceRequest $proposal): JsonResponse
    {
        abort_unless($proposal->user_id === $request->user()->id, 403);
        abort_unless($proposal->kind === 'activity', 404);
        $missing = [];
        foreach (config('portal.documents.activity', []) as $key => $label) {
            if (empty($proposal->files[$key] ?? null) && !in_array('activity.'.$key, config('portal.optional_documents', []))) {
                $missing[] = $key;
            }
        }
        return response()->json([
            'id' => $proposal->id, 'ticket' => $proposal->ticket, 'status' => $proposal->status,
            'reviewer_remarks' => $proposal->review_note,
            'details' => $proposal->details, 'files' => $proposal->files,
            'missing_requirements' => $missing,
            'submitted_at' => $proposal->created_at?->toIso8601String(),
            'updated_at' => $proposal->updated_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function reviseProposal(Request $request, ServiceRequest $proposal): JsonResponse
    {
        $this->requireCondition($proposal->user_id === $request->user()->id && $proposal->status === 'needs_revision', 403);
        $validated = $request->validate([
            'revision' => 'required|string|min:10|max:5000',
            'documents.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);
        $files = $proposal->files ?? [];
        $newPaths = [];
        try {
            foreach ($request->file('documents', []) as $key => $file) {
                $path = $file->store('requests');
                if (!$path) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['documents.'.$key => 'The file could not be saved. Please upload it again.']);
                }
                $files[$key] = ['path' => $path, 'name' => $file->getClientOriginalName()];
                $newPaths[] = $path;
            }
            DB::transaction(function () use ($proposal, $request, $files, $validated) {
                $q = ServiceRequest::lockForUpdate()->findOrFail($proposal->id);
                $this->requireCondition($q->status === 'needs_revision', 422);
                $details = [...$q->details, 'revision' => $request->revision];
                $q->update(['details' => $details, 'files' => $files, 'status' => 'pending']);
                DB::table('audit_logs')->insert(['user_id' => $request->user()->id, 'action' => 'request.resubmitted', 'subject' => $q->ticket, 'created_at' => now()]);
                \App\Support\StaffAlerts::role('slu_head', 'Revised proposal: ' . $q->ticket, '/workspace/proposals?review=' . $q->id, 'resubmitted');
            });
        } catch (\Throwable $error) {
            foreach ($newPaths as $p) Storage::delete($p);
            throw $error;
        }
        return response()->json(['message' => 'Revision sent for review.'])->header('Cache-Control', 'private, no-store');
    }

    public function achievements(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $achievements = $user->assignments()
            ->whereIn('status', ['completed', 'active'])
            ->with(['attendances' => fn ($q) => $q->where('user_id', $user->id)->where('status', 'approved')])
            ->latest('id')->get()->map(fn (Assignment $a) => [
                'id' => $a->id,
                'title' => $a->offense ?? 'Community Service',
                'description' => 'Completed service hours for ' . ($a->department ?? 'organization'),
                'venue' => $a->department ?? 'University',
                'award' => 'Service Completion',
                'date' => $a->updated_at?->toIso8601String(),
                'status' => $a->status === 'completed' ? 'Approved' : 'Under review',
                'approved_minutes' => (int) $a->approvedMinutes(),
                'required_minutes' => (int) $a->required_minutes,
            ]);

        return response()->json(['achievements' => $achievements->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function tuition(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);

        $settings = DB::table('settings')->pluck('value', 'key');
        $fees = [
            'tuition_fee' => (int) ($settings['tuition'] ?? 2000000),
            'laboratory_fee' => (int) ($settings['laboratory'] ?? 500000),
            'miscellaneous_fee' => (int) ($settings['miscellaneous'] ?? 350000),
        ];
        $scholarship = $user->requests()
            ->where('kind', 'scholarship')
            ->whereIn('status', ['unit_approved', 'awaiting_admin', 'approved'])
            ->latest('id')
            ->first();
        $rate = (int) ($scholarship?->details['discount_rate'] ?? 0);
        $total = array_sum($fees);
        $discount = array_sum(array_map(fn ($cents) => (int) round($cents * $rate / 100), $fees));
        $academicYear = $settings['academic_year'] ?? '2026-2027';
        $semester = $settings['semester'] ?? '1st Semester';

        return response()->json([
            'tuition_fee' => $fees['tuition_fee'],
            'laboratory_fee' => $fees['laboratory_fee'],
            'miscellaneous_fee' => $fees['miscellaneous_fee'],
            'discount_rate' => $rate,
            'total' => $total,
            'discount' => $discount,
            'remaining' => $total - $discount,
            'academic_year' => $academicYear,
            'semester' => $semester,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function scholar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $application = $user->requests()->where('kind', 'scholarship')->latest('id')->first();
        if (!$application) {
            return response()->json(['application' => null])->header('Cache-Control', 'private, no-store');
        }
        return response()->json([
            'application' => [
                'id' => $application->id, 'ticket' => $application->ticket, 'status' => $application->status,
                'reviewer_remarks' => $application->review_note,
                'details' => $application->details, 'files' => $application->files,
                'submitted_at' => $application->created_at?->toIso8601String(),
                'updated_at' => $application->updated_at?->toIso8601String(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function submitScholar(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $this->rejectIf($user->requests()->where('kind', 'scholarship')
            ->whereIn('status', ['pending', 'in_review', 'needs_revision', 'unit_approved', 'awaiting_admin'])->exists(),
            422, 'You already have an open scholarship application.');
        $term = DB::table('settings')->whereIn('key', ['academic_year', 'semester'])->pluck('value', 'key');
        $validated = $request->validate([
            'full_name' => 'nullable|string|max:120',
            'student_id' => 'nullable|string|max:40',
            'course' => 'nullable|string|max:100',
            'year_level' => 'nullable|string|max:30',
            'academic_year' => 'nullable|string|max:30',
            'semester' => 'nullable|in:1st Semester,2nd Semester,Summer',
            'files' => 'required|array|min:1|max:10',
            'files.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);
        $files = [];
        foreach ($request->file('files') as $index => $file) {
            $path = $file->store('requests');
            if (!$path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['files.*' => 'One or more files could not be saved. Please upload them again.']);
            }
            $files['file_'.$index] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'size' => $file->getSize()];
        }
        $details = [
            'full_name' => filled($validated['full_name']) ? $validated['full_name'] : $user->name,
            'student_id' => filled($validated['student_id']) ? $validated['student_id'] : $user->student_id,
            'course' => filled($validated['course']) ? $validated['course'] : $user->course,
            'year_level' => filled($validated['year_level']) ? $validated['year_level'] : $user->year_level,
            'academic_year' => $validated['academic_year'] ?? $term['academic_year'] ?? null,
            'semester' => $validated['semester'] ?? $term['semester'] ?? null,
            'reason' => 'Scholarship application submitted via mobile.',
        ];
        $application = DB::transaction(function () use ($user, $details, $files) {
            return ServiceRequest::create([
                'user_id' => $user->id,
                'ticket' => 'SFU-' . now()->format('ymd') . '-' . strtoupper(Str::random(6)),
                'kind' => 'scholarship', 'details' => $details, 'files' => $files,
            ]);
        });
        \App\Support\StaffAlerts::role('sfu_head', 'New scholarship application: ' . $application->ticket, '/workspace/applications?review=' . $application->id, 'submissions');
        return response()->json([
            'id' => $application->id, 'ticket' => $application->ticket, 'status' => $application->status,
            'created_at' => $application->created_at?->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function manual(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        return response()->json(['available' => Storage::disk('local')->exists('manuals/student_manual.pdf')])
            ->header('Cache-Control', 'private, no-store');
    }

    /* public function manualDownload(Request $request)
    {
        $user = $request->user();
        abort_unless($user->account_type === 'student' && !$user->isStaff(), 403);
        $path = 'manuals/student_manual.pdf';
        if (!Storage::disk('local')->exists($path)) {
            abort(404, 'The official student manual is not published yet.');
        }
        DB::table('audit_logs')->insert([
            'user_id' => $user->id, 'action' => 'manual.download', 'subject' => 'student_manual',
            'created_at' => now(),
        ]);

        return Storage::disk('local')->download($path, 'UCU-Student-Manual.pdf');
    } */
}
