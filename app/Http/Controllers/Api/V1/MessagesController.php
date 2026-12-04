<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChatMessage;
use App\Models\SchoolSetting;
use App\Support\ChatAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MessagesController extends ApiController
{
    public function index(Request $request)
    {
        $user = $request->user()->fresh();
        $schoolId = (int) $user->school_id;
        $contacts = ChatAccess::contacts($user)
            ->addSelect(['last_message_id' => ChatMessage::query()->select('id')->where('school_id', $schoolId)
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('sender_id', $user->id)->whereColumn('recipient_id', 'users.id'))
                    ->orWhere(fn ($q) => $q->where('recipient_id', $user->id)->whereColumn('sender_id', 'users.id')))
                ->latest('id')->limit(1)])
            ->addSelect(['unread_count' => ChatMessage::query()->selectRaw('count(*)')->where('school_id', $schoolId)
                ->where('recipient_id', $user->id)->whereColumn('sender_id', 'users.id')->whereNull('read_at')])
            ->orderByDesc('last_message_id')->orderBy('name')->limit(100)->get(['id', 'name', 'role']);
        $latest = ChatMessage::query()->where('school_id', $schoolId)
            ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))
            ->orderByDesc('id')->limit(100)->get()->groupBy(fn ($message) => $message->sender_id === $user->id ? $message->recipient_id : $message->sender_id);
        $messagePeerIds = $latest->keys();
        $messages = ChatMessage::query()->where('school_id', $schoolId)
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('sender_id', $user->id)->whereIn('recipient_id', $messagePeerIds))
                ->orWhere(fn ($q) => $q->where('recipient_id', $user->id)->whereIn('sender_id', $messagePeerIds)))
            ->orderByDesc('id')->get()->groupBy(fn ($message) => $message->sender_id === $user->id ? $message->recipient_id : $message->sender_id);
        $byId = $contacts->keyBy('id');
        $threads = $messages->map(function ($items, $peerId) use ($user, $byId) {
            $peer = $byId->get($peerId);
            if (! $peer) return null;
            $last = $items->first();
            return ['peer' => ['id' => $peer->id, 'name' => $peer->name, 'role' => $peer->role, 'avatar_url' => null],
                'last_message' => ['body' => $last->body, 'created_at' => $last->created_at?->toISOString(), 'from_me' => (int) $last->sender_id === (int) $user->id, 'has_attachments' => ! empty($last->attachments)],
                'unread_count' => (int) $peer->unread_count];
        })->filter()->values()->sortByDesc(fn ($thread) => $thread['last_message']['created_at'])->values();

        return $this->ok($threads, ['can_send' => $this->canSend($user)]);
    }

    public function contacts(Request $request)
    {
        $user = $request->user()->fresh();
        $search = trim((string) $request->validate(['search' => ['nullable', 'string', 'max:100']])['search']);
        $contacts = ChatAccess::contacts($user)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'role', 'email']);

        return $this->ok($contacts->map(fn ($contact) => ['id' => $contact->id, 'name' => $contact->name, 'role' => $contact->role, 'avatar_url' => null])->values(), ['can_send' => $this->canSend($user)]);
    }

    public function conversation(Request $request, int $peer)
    {
        $user = $request->user()->fresh();
        $contact = ChatAccess::contacts($user)->findOrFail($peer);
        $items = ChatMessage::between((int) $user->school_id, (int) $user->id, $peer)->orderByDesc('id')->limit(100)->get()->reverse()->values();
        ChatMessage::whereIn('id', $items->pluck('id'))->where('recipient_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
        $items->each(function ($message) use ($user) { if ((int) $message->recipient_id === (int) $user->id && $message->read_at === null) $message->read_at = now(); });
        $messages = $items->map(fn ($message) => ['id' => $message->id, 'body' => $message->body, 'created_at' => $message->created_at?->toISOString(), 'from_me' => (int) $message->sender_id === (int) $user->id, 'read_at' => $message->read_at?->toISOString(), 'attachments' => collect($message->attachments ?? [])->map(fn ($file, $index) => ['name' => $file['name'], 'mime' => $file['mime'], 'size' => (int) $file['size'], 'url' => url('/messages/'.$message->id.'/attachments/'.$index)])->values()])->values();

        return $this->ok(['peer' => ['id' => $contact->id, 'name' => $contact->name, 'role' => $contact->role, 'avatar_url' => null], 'messages' => $messages, 'can_send' => $this->canSend($user)]);
    }

    public function send(Request $request, int $peer)
    {
        $user = $request->user()->fresh();
        abort_unless($this->canSend($user), 403, 'Your school has turned off messaging for your account type.');
        $contact = ChatAccess::contacts($user)->findOrFail($peer);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000', 'required_without:attachments'],
            'client_token' => ['nullable', 'uuid'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,jpg,jpeg,png,webp,gif', 'extensions:pdf,doc,docx,xls,xlsx,ppt,pptx,txt,csv,jpg,jpeg,png,webp,gif'],
        ]);
        $key = 'chat-send:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 30), 429, 'Please wait a moment before sending more messages.');
        RateLimiter::hit($key, 60);
        $clientToken = $data['client_token'] ?? (string) Str::uuid();
        $existing = ChatMessage::where('sender_id', $user->id)->where('client_token', $clientToken)->first();
        $files = [];
        try {
            if (! $existing) {
                foreach ($request->file('attachments', []) as $attachment) {
                    $path = 'chat-attachments/'.$user->school_id.'/'.Str::uuid().'.'.strtolower($attachment->getClientOriginalExtension());
                    $files[] = ['path' => $path, 'name' => mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $attachment->getClientOriginalName()))), 0, 200), 'mime' => $attachment->getMimeType(), 'size' => $attachment->getSize()];
                    $stored = Storage::disk('local')->putFileAs(dirname($path), $attachment, basename($path));
                    throw_unless($stored, \RuntimeException::class, 'The attachment could not be stored.');
                }
            }
            $message = $existing ?? ChatMessage::create([
                'sender_id' => $user->id, 'client_token' => $clientToken, 'school_id' => $user->school_id,
                'recipient_id' => $contact->id, 'body' => trim((string) ($data['body'] ?? '')), 'attachments' => $files ?: null,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete(array_column($files, 'path'));
            report($exception);
            abort(500, 'Your message could not be sent. Please try again.');
        }

        return $this->ok(['id' => $message->id, 'body' => $message->body, 'created_at' => $message->created_at?->toISOString(), 'from_me' => true, 'read_at' => $message->read_at?->toISOString(), 'attachments' => collect($message->attachments ?? [])->map(fn ($file, $index) => ['name' => $file['name'], 'mime' => $file['mime'], 'size' => (int) $file['size'], 'url' => url('/messages/'.$message->id.'/attachments/'.$index)])->values()]);
    }

    private function canSend($user): bool
    {
        if (! in_array($user->role, ['student', 'parent'], true)) return true;
        $key = $user->role === 'student' ? 'student_messaging_enabled' : 'parent_messaging_enabled';

        return SchoolSetting::getValue((int) $user->school_id, $key, 'enabled') === 'enabled';
    }
}
