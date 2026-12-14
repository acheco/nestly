{{--
    Spec 001, R10: fallback for the 500 page when the Inertia page cannot be rendered. It loads no
    assets, shared data or database, so it can render when the app cannot.

    R4 exception: the colors are inline because app.css may not load. They copy the R4 token table
    in specs/001-frontend-foundation/spec.md (bg, text, text-muted, primary-text, light and dark);
    change them together with that table. The theme follows prefers-color-scheme, not the
    appearance cookie (R7).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('Something went wrong') }}</title>
        <style>
            :root {
                --bg: #FFFFFF;
                --text: #0E0F12;
                --text-muted: #5C626E;
                --primary-text: #2F5BD8;
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    --bg: #0E0F12;
                    --text: #ECEEF2;
                    --text-muted: #9BA1AC;
                    --primary-text: #8AA8FF;
                }
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 1.5rem;
                box-sizing: border-box;
                background: var(--bg);
                color: var(--text);
                font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
                text-align: center;
            }

            h1 {
                margin: 0 0 0.5rem;
                font-size: 1.25rem;
                font-weight: 600;
            }

            p {
                margin: 0 0 1.5rem;
                color: var(--text-muted);
            }

            a {
                color: var(--primary-text);
            }
        </style>
    </head>
    <body>
        <main>
            <h1>{{ __('Something went wrong') }}</h1>
            <p>{{ __('Please try again in a few minutes.') }}</p>
            <a href="/">{{ __('Go to home') }}</a>
        </main>
    </body>
</html>
