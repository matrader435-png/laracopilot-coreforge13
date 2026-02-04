<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - FDE TLMS</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100">
    <!-- Navigation -->
    <nav class="bg-gradient-to-r from-blue-600 to-blue-800 text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 py-4 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">FDE TLMS</h1>
                <p class="text-sm text-blue-100">Teacher Lifecycle Management System</p>
            </div>
            <div class="flex items-center space-x-4">
                <span class="text-sm">
                    {{ auth()->user()->name }}
                    @if(auth()->user()->activeRoles()->exists())
                        <span class="text-blue-200">({{ auth()->user()->activeRoles()->first()->name }})</span>
                    @endif
                </span>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="bg-white text-blue-600 px-4 py-2 rounded hover:bg-blue-50 transition">
                        Logout
                    </button>
                </form>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto px-4 py-8">
        <!-- Password Change Warning -->
        @if(auth()->user()->requiresPasswordChange())
        <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-6 rounded">
            <p class="font-bold">⚠️ Password Change Required</p>
            <p>You must change your password before accessing system features.</p>
            <a href="{{ route('password.change') }}" class="underline font-semibold">Change Password Now</a>
        </div>
        @endif

        <!-- Welcome Message -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h2 class="text-2xl font-bold text-gray-800 mb-2">Welcome, {{ auth()->user()->name }}!</h2>
            <p class="text-gray-600">
                You are logged in as 
                @if(auth()->user()->activeRoles()->exists())
                    <strong>{{ auth()->user()->activeRoles()->first()->name }}</strong>
                @else
                    <strong>User</strong>
                @endif
            </p>
            <p class="text-sm text-gray-500 mt-2">
                Hierarchy Unit: 
                @if(auth()->user()->hierarchyUnit)
                    <strong>{{ auth()->user()->hierarchyUnit->name }}</strong>
                @else
                    <em>Not assigned</em>
                @endif
            </p>
        </div>

        <!-- User Info Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
            <!-- Account Status -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-gray-500 text-sm">Account Status</p>
                        <p class="text-2xl font-bold 
                            @if(auth()->user()->status === 'active') text-green-600
                            @elseif(auth()->user()->status === 'suspended') text-red-600
                            @else text-yellow-600 @endif">
                            {{ ucfirst(auth()->user()->status) }}
                        </p>
                    </div>
                    <div class="text-4xl">
                        @if(auth()->user()->status === 'active')
                            ✅
                        @elseif(auth()->user()->status === 'suspended')
                            🚫
                        @else
                            🔒
                        @endif
                    </div>
                </div>
            </div>

            <!-- Last Login -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-gray-500 text-sm">Last Login</p>
                        <p class="text-lg font-semibold text-gray-800">
                            @if(auth()->user()->last_login_at)
                                {{ auth()->user()->last_login_at->diffForHumans() }}
                            @else
                                First login
                            @endif
                        </p>
                        @if(auth()->user()->last_login_ip)
                            <p class="text-xs text-gray-500">IP: {{ auth()->user()->last_login_ip }}</p>
                        @endif
                    </div>
                    <div class="text-4xl">🕐</div>
                </div>
            </div>

            <!-- Permissions -->
            <div class="bg-white rounded-lg shadow p-6">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-gray-500 text-sm">Active Roles</p>
                        <p class="text-2xl font-bold text-blue-600">
                            {{ auth()->user()->activeRoles()->count() }}
                        </p>
                    </div>
                    <div class="text-4xl">👤</div>
                </div>
            </div>
        </div>

        <!-- Active Roles List -->
        @if(auth()->user()->activeRoles()->exists())
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h3 class="text-xl font-bold text-gray-800 mb-4">Your Active Roles</h3>
            <div class="space-y-2">
                @foreach(auth()->user()->activeRoles()->get() as $role)
                <div class="flex items-center justify-between p-3 bg-blue-50 rounded">
                    <div>
                        <p class="font-semibold text-gray-800">{{ $role->name }} ({{ $role->code }})</p>
                        <p class="text-sm text-gray-600">{{ $role->description }}</p>
                    </div>
                    <span class="px-3 py-1 bg-blue-600 text-white rounded text-sm">Active</span>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        <!-- System Notice -->
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-6">
            <h3 class="text-lg font-bold text-blue-800 mb-2">🔐 Security Notice</h3>
            <ul class="text-sm text-blue-700 space-y-1">
                <li>✓ All your actions are logged and auditable</li>
                <li>✓ Authorization: Role + Permission + Hierarchy</li>
                <li>✓ Access is restricted to your organizational scope</li>
                <li>✓ Account auto-locks after 5 failed login attempts</li>
            </ul>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white mt-12 py-6">
        <div class="max-w-7xl mx-auto px-4 text-center">
            <p>&copy; {{ date('Y') }} Federal Directorate of Education. All rights reserved.</p>
            <p class="text-sm text-gray-400 mt-2">TLMS v1.0 - User Entity Module</p>
        </div>
    </footer>
</body>
</html>
