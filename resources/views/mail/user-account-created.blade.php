<x-mail::message>
# Your account is ready

Hello {{ $name }},

An account has been created for you on {{ config('app.name') }}.

<x-mail::panel>
**Sign-in email:** {{ $email }}

@if ($duties !== [])
**Your roles:** {{ implode(', ', $duties) }}
@endif
</x-mail::panel>

## How to sign in

1. Open [{{ $loginUrl }}]({{ $loginUrl }})
2. Enter this email address and continue.
3. We will email you a sign-in code.
4. Enter the code on the verification page.

There is no password to remember &mdash; the sign-in code is all you need.

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
