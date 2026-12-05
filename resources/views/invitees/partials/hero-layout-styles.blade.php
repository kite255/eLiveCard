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
.hero-overlay-grid > .hero-layout-info { grid-area:1/1; align-self:end; padding:1rem; color:white; background:linear-gradient(180deg,rgba(15,23,42,.72),rgba(15,23,42,.90)); }
.hero-overlay-grid > .hero-layout-info .hero-heading { font-size:clamp(1.125rem,4.5vw,1.6rem); }
</style>
