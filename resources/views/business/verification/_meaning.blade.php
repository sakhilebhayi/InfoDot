                <section id="meaning" class="ix-settings__sec">
                    <h2>What verification means</h2>
                    <p class="ix-biz__prose ix-vflush">A person at InfoDot who is not part of your business reviews what you send. Approval needs at least two confirmed checks, and one of them is always a review of registration or founding documents:</p>
                    <ul class="ix-trust__checks">
                        @foreach (\App\Models\BusinessVerification::CHECKS as $label)<li>{{ $label }}</li>@endforeach
                    </ul>
                    <p class="ix-hint ix-vgap">InfoDot does not check company registries or telephone numbers automatically — nothing like that is connected, so the plate never claims it. Verification lasts a year. Changing the business’s name, registration details or website sends it back for a quick review.</p>
                    <p class="ix-hint">Who sees your documents: only your business’s owner and administrators, and InfoDot reviewers. They are never public, and are deleted a year after an application is closed. Please do not send ID documents unless a reviewer asks.</p>
                </section>
