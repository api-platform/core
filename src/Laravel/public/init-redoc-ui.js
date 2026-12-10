// The bundle URL comes from the template, which resolves asset packages and versions;
// importing that same URL reuses the module the page already loaded.
const { init } = await import(document.getElementById('redoc-standalone').src);
const data = JSON.parse(document.getElementById('swagger-data').innerText);

// Redoc offers a download only for a URL, so the inline description gets a blob URL.
const download = URL.createObjectURL(new Blob([JSON.stringify(data.spec, null, 2)], { type: 'application/json' }));

init(data.spec, { disableTelemetry: true, downloadUrls: [{ title: 'openapi.json', url: download }] }, document.getElementById('swagger-ui'));
