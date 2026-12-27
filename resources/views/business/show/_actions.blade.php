                @if (($bookable ?? false) && ($preview || ! $isMember))
                    <div class="ix-biz__editbtn">
                        @if ($preview)
                            <span class="ix-btn ix-btn--primary" aria-disabled="true"><span class="material-symbols-rounded" aria-hidden="true">task_alt</span>Book an appointment</span>
                        @elseif (! $isMember)
                            <a href="{{ route('business.book', $team) }}" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">task_alt</span>Book an appointment</a>
                        @endif
                    </div>
                @endif
                @if (($requestable ?? false) && ($preview || ! $isMember))
                    <div class="ix-biz__editbtn">
                        @if ($preview)
                            <span class="ix-btn ix-btn--primary" aria-disabled="true"><span class="material-symbols-rounded" aria-hidden="true">task_alt</span>Request an appointment</span>
                        @else
                            <a href="{{ route('business.appointment-request', $team) }}" class="ix-btn ix-btn--primary"><span class="material-symbols-rounded" aria-hidden="true">task_alt</span>Request an appointment</a>
                        @endif
                    </div>
                @endif
                @if (! $isMember && ! $preview && $team->acceptsEnquiries())
                    <div class="ix-biz__editbtn">
                        <a href="{{ route('business.message', $team) }}" class="ix-btn ix-btn--primary">
                            <span class="material-symbols-rounded" aria-hidden="true">chat</span>Message business
                        </a>
                    </div>
                @elseif ($preview && $team->acceptsEnquiries())
                    <div class="ix-biz__editbtn"><span class="ix-btn ix-btn--primary" aria-disabled="true"><span class="material-symbols-rounded" aria-hidden="true">chat</span>Message business</span></div>
                @endif
                @if ($isMember)
                    <div class="ix-biz__editbtn">
                        <a href="{{ route('business.inbox', $team) }}" class="ix-btn ix-btn--ghost">
                            <span class="material-symbols-rounded" aria-hidden="true">inbox</span>Inbox
                        </a>
                    </div>
                @endif
                @if ($canManageBookings ?? false)
                    <div class="ix-biz__editbtn">
                        <a href="{{ route('business.booking.settings', $team) }}" class="ix-btn ix-btn--ghost">
                            <span class="material-symbols-rounded" aria-hidden="true">tune</span>Manage bookings
                        </a>
                    </div>
                @endif
                @if ($ownScheduleUrl ?? null)
                    <div class="ix-biz__editbtn">
                        <a href="{{ $ownScheduleUrl }}" class="ix-btn ix-btn--ghost">
                            <span class="material-symbols-rounded" aria-hidden="true">tune</span>My booking hours
                        </a>
                    </div>
                @endif
                @if ($canEdit)
                    <div class="ix-biz__editbtn">
                        <a href="{{ route('business.show', [$team, 'as' => 'visitor']) }}" class="ix-btn ix-btn--ghost">
                            <span class="material-symbols-rounded" aria-hidden="true">visibility</span>Preview as a visitor
                        </a>
                        <a href="{{ route('business.edit', $team) }}" class="ix-btn ix-btn--ghost">
                            <span class="material-symbols-rounded" aria-hidden="true">edit</span>Edit profile
                        </a>
                    </div>
                @endif
