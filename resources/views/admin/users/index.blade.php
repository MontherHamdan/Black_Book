@extends('admin.layout')

@section('content')
    <!-- Header Section -->
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center p-3">
                <h1 class="mb-0 text-primary">Manage Users</h1>
                <a href="{{ route('users.create') }}" class="btn btn-success">
                    <i class="fas fa-plus me-1"></i> Add New User
                </a>
            </div>
        </div>
    </div>

    <!-- Cards Grid -->
    <div class="row">
        @forelse($users as $user)
            <div class="col-md-6 col-lg-4 col-xl-3">
                <div class="card shadow-sm mb-4">
                    <div class="card-body text-center">
                        @if ($user->image)
                            <img src="{{ asset('storage/' . $user->image) }}" alt="User Image" class="rounded-circle mb-3 mx-auto"
                                style="width: 80px; height: 80px; object-fit: cover;">
                        @else
                            <div class="bg-secondary rounded-circle d-flex align-items-center justify-content-center mb-3 mx-auto"
                                style="width: 80px; height: 80px;">
                                <span class="text-white small">{{ $user->name }}</span>
                            </div>
                        @endif

                        <h5 class="card-title mb-1">{{ $user->name }}</h5>
                        <p class="card-text mb-1">{{ $user->email }}</p>
                        <p class="card-text mb-1">{{ $user->title ?? 'N/A' }}</p>

                        @php
                            if ($user->isAdmin()) {
                                $roleLabel = 'Admin';
                                $roleClass = 'bg-success';
                            } elseif ($user->isDesigner()) {
                                $roleLabel = 'Designer';
                                $roleClass = 'bg-info';
                            } elseif ($user->isSupervisor()) {
                                $roleLabel = 'Supervisor';
                                $roleClass = 'bg-warning text-dark';
                            } elseif ($user->isPrinter()) {
                                $roleLabel = 'Printer';
                                $roleClass = 'bg-dark';
                            } elseif ($user->role === \App\Models\User::ROLE_WORKSHOP) {
                                $roleLabel = 'المشغل';
                                $roleClass = 'bg-primary';
                            } else {
                                $roleLabel = 'User';
                                $roleClass = 'bg-secondary';
                            }
                        @endphp

                        <p class="card-text">
                            <span class="badge {{ $roleClass }}">
                                {{ $roleLabel }}
                            </span>
                        </p>
                    </div>
                    <div class="card-footer bg-transparent border-top-0 text-center">
                        <a href="{{ route('users.edit', $user) }}" class="btn btn-outline-primary btn-sm me-1" title="Edit">
                            <i class="fas fa-edit"></i>
                        </a>

                        <form action="{{ route('users.destroy', $user) }}" method="POST" class="d-inline-block">
                            @csrf
                            @method('DELETE')
                            <button type="button" class="btn btn-outline-danger btn-sm sa-warning-btn" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <p class="text-center text-muted">No users found.</p>
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    <div class="row">
        <div class="col-12">
            <div class="d-flex justify-content-end">
                {{ $users->links() }}
            </div>
        </div>
    </div>
@endsection
