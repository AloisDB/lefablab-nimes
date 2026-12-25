// Before the first paint (classic script in the <head>, src/layouts/Base.astro): with this class the CSS may hide what
// the page module reveals or draws later (src/styles/global.css). A file, not inline: the site's CSP runs no script
// written in the page (deploy/nginx-lefablab.conf).
document.documentElement.classList.add("js");
