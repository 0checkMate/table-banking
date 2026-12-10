<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'Table Banking') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-gray-100 text-gray-900 antialiased">
        <main class="mx-auto flex min-h-screen max-w-xl flex-col items-center justify-center px-6 text-center">
            <h1 class="text-3xl font-semibold">{{ config('app.name', 'Table Banking') }}</h1>

            <p class="mt-4 text-lg text-gray-700">
                A multi-group record-keeping system for table banking groups (chamas):
                members, contributions, loans, repayments and member statements.
            </p>

            <p class="mt-2 text-sm text-gray-500">
                A ledger, not a bank. Your money stays in your group's own accounts.
            </p>

            <nav class="mt-8 flex items-center justify-center gap-4">
                @auth
                    <a href="{{ route('dashboard') }}" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-medium text-white hover:bg-black">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" class="rounded-md bg-gray-900 px-5 py-2 text-sm font-medium text-white hover:bg-black">
                        Log in
                    </a>
                    <a href="{{ route('register') }}" class="rounded-md border border-gray-300 bg-white px-5 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50">
                        Register
                    </a>
                @endauth
            </nav>
        </main>
    </body>
</html>
