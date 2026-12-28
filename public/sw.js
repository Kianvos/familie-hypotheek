self.addEventListener('fetch', (event) => {
    const { request } = event
    const url = new URL(request.url)
    if (
        request.mode !== 'navigate' ||
        request.method !== 'GET' ||
        url.origin !== self.location.origin ||
        url.pathname !== '/'
    )
        return

    event.respondWith(
        fetch(request).catch(
            () =>
                new Response(
                    `<!doctype html>
        <html lang="nl"><head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Familiehypotheek · Geen verbinding</title>
            <style>
                body{margin:0;display:grid;place-items:center;min-height:100dvh;background:#f8f9f6;color:#182f2b;font:1rem/1.5 system-ui}
                main{max-width:22rem;padding:2rem} a{display:inline-block;background:#14614e;color:white;border-radius:12px;padding:12px 20px;text-decoration:none}
            </style>
        </head><body><main>
            <strong>Familiehypotheek</strong><h1>Geen verbinding</h1>
            <p>Controleer je internetverbinding en open je administratie opnieuw.</p>
            <a href="/">Opnieuw proberen</a>
        </main></body></html>`,
                    {
                        status: 503,
                        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
                    },
                ),
        ),
    )
})
