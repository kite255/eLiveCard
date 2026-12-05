<style>
[data-hero-layout] .hero-layout-info { position:relative; z-index:1; min-width:0; }
[data-hero-layout][data-hero-alignment="left"] .hero-layout-info .justify-center { justify-content:flex-start; }
[data-hero-layout][data-hero-alignment="right"] .hero-layout-info .justify-center { justify-content:flex-end; }
[data-hero-layout] .hero-layout-info .text-center { text-align:inherit; }
[data-hero-layout="minimal"] .hero-layout-info { background:#fff; color:#213B73; }
[data-hero-layout="minimal"] .hero-layout-info p { color:inherit; }
[data-hero-layout="minimal"] .hero-layout-info .hero-message { color:#475569; }
.hero-overlay-grid { display:grid; grid-template-columns:minmax(0,1fr); grid-template-rows:minmax(220px,auto); }
.hero-overlay-grid > .hero-photo, .hero-overlay-grid > .hero-preview-photo { grid-area:1/1; height:100% !important; min-height:0; position:relative; }
.hero-overlay-grid > .hero-photo:not(.is-original) img, .hero-overlay-grid > .hero-preview-photo:not(.is-original) img { display:block; width:100%; }
.hero-overlay-grid > .is-original img { display:block; width:100%; height:auto; }
.hero-overlay-grid > .hero-layout-info { grid-area:1/1; align-self:end; padding:1rem; color:white; background:transparent; text-shadow:0 1px 3px rgba(0,0,0,.65); }
.hero-overlay-grid > .hero-photo, .hero-overlay-grid > .hero-preview-photo { z-index:0; }
.hero-overlay-grid > .classic-hero-gradient { grid-area:1/1; align-self:stretch; justify-self:stretch; z-index:1; position:relative; pointer-events:none; }
.hero-overlay-grid > .hero-layout-info { z-index:2; }
.hero-overlay-grid > .hero-layout-info .hero-heading { font-size:clamp(1.125rem,4.5vw,1.6rem); }
 .hero-photo[data-cover-fit="contain"]:has(> .hero-blend-backdrop),
.hero-preview-photo[data-cover-fit="contain"]:has(> .hero-blend-backdrop) {
    display:flex; align-items:center; justify-content:center;
}
[data-cover-fit="contain"][data-cover-position^="left "]:has(> .hero-blend-backdrop) { justify-content:flex-start; }
[data-cover-fit="contain"][data-cover-position^="right "]:has(> .hero-blend-backdrop) { justify-content:flex-end; }
[data-cover-fit="contain"][data-cover-position$=" top"]:has(> .hero-blend-backdrop) { align-items:flex-start; }
[data-cover-fit="contain"][data-cover-position$=" bottom"]:has(> .hero-blend-backdrop) { align-items:flex-end; }
/* Contain keeps the full photograph. A blurred duplicate fills unused space. */
.hero-photo[data-cover-fit="contain"] > .hero-blend-backdrop,
.hero-preview-photo[data-cover-fit="contain"] > .hero-blend-backdrop {
    position:absolute; inset:0; width:100%; height:100%; object-fit:cover;
    filter:blur(24px); transform:scale(1.12); opacity:.85; pointer-events:none;
}
.hero-photo[data-cover-fit="contain"]:has(> .hero-blend-backdrop) > .hero-cover,
.hero-preview-photo[data-cover-fit="contain"]:has(> .hero-blend-backdrop) > .hero-preview-foreground {
    position:relative; width:auto !important; height:auto !important; max-width:100%; max-height:100%; object-fit:contain;
    -webkit-mask-image:linear-gradient(to right,transparent 0%,#000 7%,#000 93%,transparent 100%);
    mask-image:linear-gradient(to right,transparent 0%,#000 7%,#000 93%,transparent 100%);
}
</style>
