<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - FDE TLMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-blue-600 to-blue-800 min-h-screen flex items-center justify-center">
    <div class="bg-white rounded-lg shadow-2xl p-8 w-full max-w-md">
        <!-- Logo/Header -->
        <div class="text-center mb-8">
            <h1 class="text-3xl font-bold text-gray-800">FDE TLMS</h1>
            <p class="text-gray-600 mt-2">Teacher Lifecycle Management System</p>
        </div>

        <!-- Login Form -->
        <form method="POST" action="{{ route('login') }}">
            @csrf

            <!-- Email -->
            <div class="mb-4">
                <label for="email" class="block text-gray-700 font-semibold mb-2">Email Address</label>
                <input 
                    type="email" 
                    id="email" 
                    name="email" 
                    value="{{ old('email') }}"
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-500 @enderror"
                    required 
                    autofocus
                    autocomplete="username"
                >
                @error('email')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Password -->
            <div class="mb-6">
                <label for="password" class="block text-gray-700 font-semibold mb-2">Password</label>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 @error('password') border-red-500 @enderror"
                    required
                    autocomplete="current-password"
                >
                @error('password')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Remember Me -->
            <div class="mb-6 flex items-center">
                <input 
                    type="checkbox" 
                    id="remember" 
                    name="remember" 
                    class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500"
                >
                <label for="remember" class="ml-2 text-gray-700">Remember me</label>
            </div>

            <!-- Submit Button -->
            <button 
                type="submit" 
                class="w-full bg-blue-600 text-white py-3 rounded-lg font-semibold hover:bg-blue-700 transition duration-300"
            >
                Login
            </button>
        </form>

        <!-- System Notice -->
        <div class="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-lg">
            <p class="text-xs text-blue-800">
                <strong>System Notice:</strong> All login attempts are monitored and logged. 
                Accounts will be automatically locked after 5 failed login attempts.
            </p>
        </div>

        <!-- Test Credentials (Development Only) -->
        @if(app()->environment('local', 'development'))
        <div class="mt-6 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
            <p class="text-xs text-yellow-800 font-semibold mb-2">Test Credentials (Development):</p>
            <ul class="text-xs text-yellow-700 space-y-1">
                <li>Super Admin: <code>admin@fde.gov.pk</code> / <code>admin123</code></li>
                <li>Director: <code>director@fde.gov.pk</code> / <code>director123</code></li>
                <li>School Head: <code>principal@fde.gov.pk</code> / <code>principal123</code></li>
                <li>Teacher: <code>teacher@fde.gov.pk</code> / <code>teacher123</code></li>
            </ul>
        </div>
        @endif
    </div>

    <!-- Footer -->
    <div class="absolute bottom-4 text-center text-white text-sm w-full">
        <p>&copy; {{ date('Y') }} Federal Directorate of Education. All rights reserved.</p>
    </div>
</body>
</html>
