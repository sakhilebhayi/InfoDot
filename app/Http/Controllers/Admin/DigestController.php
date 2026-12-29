<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\DigestMail;
use App\Models\DigestEdition;
use App\Support\Processes\Rhythm;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Business Growth Digest editor in the Growth Centre, D1 (owner brief 2026-12-15). Any platform administrator may write, preview and
 * approve an edition (owner decision 2026-12-15). The only email this sends is a test to the administrator who asks for it.
 */
class DigestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys((array) config('digest.themes')))],
            'date' => ['required', 'date', 'after_or_equal:'.Rhythm::today()->toDateString()],
            'title' => ['required', 'string', 'max:160'],
        ]);

        $edition = DigestEdition::create([
            'slug' => $this->slug($data['date'], $data['title']),
            'theme' => $data['theme'],
            'title' => trim($data['title']),
            'send_at' => $this->sendAt($data['date'], (string) config('digest.themes.'.$data['theme'].'.time')),
            'status' => DigestEdition::DRAFT,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.growth.digest.edit', $edition);
    }

    public function edit(DigestEdition $edition): View
    {
        $edition->load('sections');

        return view('admin.growth.digest-edit', [
            'edition' => $edition,
            'themes' => (array) config('digest.themes'),
            'sections' => DigestEdition::SECTIONS,
            'tz' => (string) config('app.display_timezone'),
        ]);
    }

    public function update(Request $request, DigestEdition $edition): RedirectResponse
    {
        abort_if($edition->isPublished(), 403, 'A published edition stays as it was sent.');

        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys((array) config('digest.themes')))],
            'title' => ['required', 'string', 'max:160'],
            'opening' => ['nullable', 'string', 'max:1200'],
            'audience' => ['nullable', 'string', 'max:160'],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'sections' => ['nullable', 'array'],
            'sections.*.heading' => ['nullable', 'string', 'max:160'],
            'sections.*.body' => ['nullable', 'string', 'max:4000'],
            'sections.*.link_url' => ['nullable', 'string', 'max:500', fn ($attr, $value, $fail) => $this->ownLink((string) $value) ? null : $fail('Links go to InfoDot or a Dot platform. Put an outside page in Source instead.')],
            'sections.*.link_label' => ['nullable', 'string', 'max:120'],
            'sections.*.source_name' => ['nullable', 'string', 'max:160'],
            'sections.*.source_url' => ['nullable', 'url:https', 'max:500'],
        ]);

        $edition->update([
            'theme' => $data['theme'],
            'title' => trim($data['title']),
            'opening' => filled($data['opening'] ?? null) ? trim($data['opening']) : null,
            'audience' => filled($data['audience'] ?? null) ? trim($data['audience']) : null,
            'send_at' => $this->sendAt($data['date'], $data['time']),
        ]);

        foreach (array_keys(DigestEdition::SECTIONS) as $kind) {
            $in = array_map(fn ($v) => filled($v) ? trim((string) $v) : null, (array) ($data['sections'][$kind] ?? []));
            $values = array_intersect_key($in + array_fill_keys(['heading', 'body', 'link_url', 'link_label', 'source_name', 'source_url'], null), array_flip(['heading', 'body', 'link_url', 'link_label', 'source_name', 'source_url']));
            if (array_filter($values) === []) {
                $edition->sections()->where('kind', $kind)->delete();

                continue;
            }
            $edition->sections()->updateOrCreate(['kind' => $kind], $values);
        }

        // Changing an approved edition sends it back for another look.
        if ($edition->status === DigestEdition::APPROVED) {
            $edition->update(['status' => DigestEdition::DRAFT, 'approved_by' => null, 'approved_at' => null]);
            Toast::flash('Saved. It changed after it was approved, so it needs approving again.');
        } else {
            Toast::flash('Saved.');
        }

        return redirect()->route('admin.growth.digest.edit', $edition);
    }

    public function approve(Request $request, DigestEdition $edition): RedirectResponse
    {
        abort_if($edition->isPublished(), 403);
        $edition->load('sections');

        if (($missing = $edition->missing()) !== []) {
            return back()->withErrors(['approve' => 'Add '.$this->sentence($missing).' before approving.']);
        }
        if ($edition->send_at->isPast()) {
            return back()->withErrors(['approve' => 'Its send time has passed. Choose a new time first.']);
        }

        $edition->update(['status' => DigestEdition::APPROVED, 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        Toast::flash('Approved. It is published on '.$edition->send_at->timezone((string) config('app.display_timezone'))->format('l j F \a\t H:i').'.');

        return redirect()->route('admin.growth.digest.edit', $edition);
    }

    public function withdraw(DigestEdition $edition): RedirectResponse
    {
        abort_if($edition->isPublished(), 403);
        $edition->update(['status' => DigestEdition::DRAFT, 'approved_by' => null, 'approved_at' => null]);
        Toast::flash('Back to draft. It will not be published unless it is approved again.');

        return redirect()->route('admin.growth.digest.edit', $edition);
    }

    public function destroy(DigestEdition $edition): RedirectResponse
    {
        abort_if($edition->isPublished(), 403);
        $edition->delete();
        Toast::flash('Edition deleted.');

        return redirect()->route('admin.growth', 'digest');
    }

    public function preview(DigestEdition $edition): View
    {
        return view('digest.show', ['edition' => $edition->load('sections'), 'preview' => true]);
    }

    /** A test to the administrator asking, and nobody else. */
    public function test(Request $request, DigestEdition $edition): RedirectResponse
    {
        Mail::to($request->user()->email)->send(new DigestMail($edition->load('sections'), $request->user(), test: true));
        Toast::flash('A test was sent to '.$request->user()->email.'.');

        return redirect()->route('admin.growth.digest.edit', $edition);
    }

    private function sendAt(string $date, string $time): Carbon
    {
        return Carbon::parse($date.' '.$time, (string) config('app.display_timezone'))->utc();
    }

    private function slug(string $date, string $title): string
    {
        $base = Carbon::parse($date)->format('Y-m-d').'-'.Str::limit(Str::slug($title), 120, '');
        $slug = $base;
        for ($n = 2; DigestEdition::where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /** A path on InfoDot, or an address on InfoDot or a Dot platform. */
    private function ownLink(string $value): bool
    {
        if ($value === '' || (str_starts_with($value, '/') && ! str_starts_with($value, '//'))) {
            return true;
        }
        $host = parse_url($value, PHP_URL_HOST);
        if (! is_string($host) || parse_url($value, PHP_URL_SCHEME) !== 'https') {
            return false;
        }
        $own = collect((array) config('ecosystem.platforms'))->pluck('url')->push(config('app.url'))
            ->map(fn ($u) => parse_url((string) $u, PHP_URL_HOST))->filter()->all();

        return in_array(strtolower($host), array_map('strtolower', $own), true);
    }

    /** @param  list<string>  $items */
    private function sentence(array $items): string
    {
        return count($items) > 1 ? implode(', ', array_slice($items, 0, -1)).' and '.end($items) : $items[0];
    }
}
