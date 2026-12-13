<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>EduSecure - Vérification 2FA</title>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet" media="print" onload="this.media='all'"/>
@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f6f6f8] font-display flex items-center justify-center p-6">
<div class="w-full max-w-md">
    <div class="flex items-center justify-center gap-3 mb-8">
        <div class="flex items-center justify-center size-12 rounded-xl bg-primary text-white">
            <span class="material-symbols-outlined" style="font-variation-settings:'FILL' 1">verified_user</span>
        </div>
        <div>
            <h1 class="text-2xl font-bold leading-none">EduSecure</h1>
            <p class="text-[#4c669a] text-sm mt-1">Vérification en deux étapes</p>
        </div>
    </div>
    <form method="POST" action="{{ route('login.2fa') }}" class="bg-white rounded-xl border border-[#e7ebf3] shadow-sm p-8 flex flex-col gap-5">
        @csrf
        <div>
            <h2 class="text-xl font-bold">Code de sécurité ({{ strtoupper($methode) }})</h2>
            <p class="text-sm text-[#4c669a] mt-1">Entrez le code à 6 chiffres envoyé pour <b>{{ $email }}</b>.</p>
        </div>
        @if($codeLocal)
            <div class="p-3 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 text-xs">
                Mode local : votre code de vérification est <b class="font-mono text-sm">{{ $codeLocal }}</b>
            </div>
        @endif
        @if($errors->any())
            <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">{{ $errors->first() }}</div>
        @endif
        <label class="flex flex-col gap-2">
            <span class="text-sm font-medium">Code à 6 chiffres</span>
            <input type="text" name="code" maxlength="6" pattern="\d{6}" required autofocus placeholder="123456"
                   class="h-11 rounded-lg border-[#cfd7e7] bg-[#f8f9fc] text-center font-mono text-lg tracking-widest focus:border-primary"/>
        </label>
        <button class="h-11 rounded-lg bg-primary text-white font-bold hover:bg-blue-700">Valider et se connecter</button>
        <a href="{{ route('login') }}" class="text-center text-sm text-[#4c669a] hover:text-primary">← Retour à la connexion</a>
    </form>
</div>
</body>
</html>
