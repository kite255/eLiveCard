<script>
(() => {
    const mobile = window.matchMedia('(max-width: 639px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const interval = 5000;
    const interactionDelay = 10000;

    document.querySelectorAll('[data-public-carousel-section]').forEach(section => {
        const track = section.querySelector('[data-public-carousel]');
        const toggle = section.querySelector('[data-carousel-toggle]');
        const cards = Array.from(track?.children || []);
        if (!track || !toggle || cards.length < 2) return;

        let paused = false;
        let visible = false;
        let interacting = false;
        let hovering = false;
        let focused = false;
        let timer = null;
        let resumeAfter = 0;

        function stop() {
            if (timer !== null) window.clearTimeout(timer);
            timer = null;
        }

        function canPlay() {
            return mobile.matches && !reducedMotion.matches && !paused
                && visible && !document.hidden && !interacting && !hovering
                && !focused && track.scrollWidth > track.clientWidth + 2;
        }

        function advance() {
            const max = track.scrollWidth - track.clientWidth;
            const start = track.getBoundingClientRect().left;
            const positions = cards.map(card => Math.min(max, Math.max(0,
                card.getBoundingClientRect().left - start + track.scrollLeft)));
            const next = positions.find(position => position > track.scrollLeft + 3);
            track.scrollTo({ left: next === undefined ? 0 : next, behavior: 'smooth' });
        }

        function schedule() {
            stop();
            if (!canPlay()) return;
            const delay = Math.max(interval, resumeAfter - Date.now());
            timer = window.setTimeout(() => {
                timer = null;
                if (!canPlay()) return;
                advance();
                schedule();
            }, delay);
        }

        function updateToggle() {
            toggle.hidden = !mobile.matches || reducedMotion.matches;
            toggle.setAttribute('aria-label', paused ? toggle.dataset.playLabel : toggle.dataset.pauseLabel);
            toggle.querySelector('[data-pause-icon]').style.display = paused ? 'none' : '';
            toggle.querySelector('[data-play-icon]').style.display = paused ? '' : 'none';
            toggle.querySelector('[data-play-icon]').hidden = !paused;
        }

        function deferResume() {
            resumeAfter = Date.now() + interactionDelay;
            schedule();
        }

        toggle.addEventListener('click', () => {
            paused = !paused;
            resumeAfter = 0;
            updateToggle();
            schedule();
        });

        track.addEventListener('pointerdown', () => {
            interacting = true;
            stop();
        });
        const release = () => {
            if (!interacting) return;
            interacting = false;
            deferResume();
        };
        window.addEventListener('pointerup', release);
        window.addEventListener('pointercancel', release);
        track.addEventListener('wheel', deferResume, { passive: true });
        track.addEventListener('keydown', deferResume);
        track.addEventListener('pointerenter', event => {
            if (event.pointerType === 'mouse') { hovering = true; stop(); }
        });
        track.addEventListener('pointerleave', event => {
            if (event.pointerType === 'mouse') { hovering = false; deferResume(); }
        });
        track.addEventListener('focusin', () => { focused = true; stop(); });
        track.addEventListener('focusout', event => {
            if (!track.contains(event.relatedTarget)) { focused = false; deferResume(); }
        });

        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                visible = entries[0].isIntersecting;
                schedule();
            }, { threshold: 0.1 });
            observer.observe(track);
        } else {
            // No automatic motion when visibility cannot be observed reliably.
            toggle.hidden = true;
            return;
        }

        const refresh = () => { updateToggle(); schedule(); };
        mobile.addEventListener('change', refresh);
        reducedMotion.addEventListener('change', refresh);
        document.addEventListener('visibilitychange', schedule);
        window.addEventListener('resize', schedule, { passive: true });
        refresh();
    });
})();
</script>
