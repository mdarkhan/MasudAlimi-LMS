<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\NoticeRequest;
use App\Models\Notice;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NoticeController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly SettingService $settings) {}

    public function index(): View
    {
        return view('admin.notices.index', [
            'notices' => Notice::query()->orderByDesc('priority')->orderByDesc('id')->paginate(PerPage::resolve(request()))->withQueryString(),
            'ticker' => Notice::ticker(),
            'tickerSpeed' => (int) $this->settings->get('notice_ticker_speed'),
        ]);
    }

    /** How fast the line under the public menu moves (owner 2026-12-24). */
    public function tickerSpeed(Request $request): RedirectResponse
    {
        [$min, $max] = Notice::TICKER_SPEEDS;
        $speed = (int) $request->validate(['speed' => ['required', 'integer', "between:$min,$max"]])['speed'];
        $before = (int) $this->settings->get('notice_ticker_speed');
        $this->settings->set(['notice_ticker_speed' => $speed], $request->user());
        $this->audit->log('settings.ticker_updated', null, ['speed' => $before], ['speed' => $speed], $request->user());

        return back()->with('success', __('notices.speed_saved'));
    }

    public function store(NoticeRequest $request): RedirectResponse
    {
        $notice = Notice::query()->create($request->noticeData() + ['created_by' => $request->user()->getKey()]);
        $this->audit->log('notice.created', $notice, after: ['audience' => $notice->audience, 'priority' => $notice->priority, 'show_ticker' => $notice->show_ticker]);

        return back()->with('success', __('notices.saved'));
    }

    public function update(NoticeRequest $request, Notice $notice): RedirectResponse
    {
        $notice->update($request->noticeData());
        $this->audit->log('notice.updated', $notice, after: ['audience' => $notice->audience, 'is_active' => $notice->is_active]);

        return back()->with('success', __('notices.saved'));
    }

    public function toggle(Notice $notice): RedirectResponse
    {
        $notice->update(['is_active' => ! $notice->is_active]);
        $this->audit->log('notice.updated', $notice, after: ['is_active' => $notice->is_active]);

        return back()->with('success', __('notices.saved'));
    }

    public function destroy(Notice $notice): RedirectResponse
    {
        $this->audit->log('notice.deleted', $notice, before: ['body' => $notice->body]);
        $notice->delete();

        return back()->with('success', __('notices.deleted'));
    }
}
