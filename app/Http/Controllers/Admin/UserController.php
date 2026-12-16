<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;

class UserController extends Controller
{
    /**
     * Hiển thị danh sách người dùng
     */
    public function index(Request $request)
    {
        $query = User::query()
            ->where(function ($q) {
                $q->whereNull('role')->orWhere('role', '!=', 'guest');
            })
            ->where('email', 'not like', '%@guest.camerahub.vn')
            ->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $role = $request->role;
            if ($role === 'customer' || $role === 'user') {
                $query->whereIn('role', ['customer', 'user']);
            } else {
                $query->where('role', $role);
            }
        }

        $users = $query->get()->map(function ($u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->role === 'admin' ? 'admin' : 'customer',
                'created_at' => $u->created_at ? $u->created_at->format('d/m/Y H:i') : '',
            ];
        });

        return response()->json($users);
    }

    /**
     * Hiển thị chi tiết người dùng
     */
    public function show(Request $request, $id)
    {
        $user = User::with(['orders' => fn ($q) => $q->latest()->limit(5)])->findOrFail($id);

        return response()->json($user);
    }

    /**
     * Lưu người dùng mới vào CSDL
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6',
            'role' => 'required|in:admin,user,customer',
            'phone' => 'nullable|string|max:20',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role === 'user' ? 'customer' : $request->role,
            'phone' => $request->phone,
        ]);

        return response()->json([
            'message' => 'Thêm người dùng thành công.',
            'user' => $user,
        ], 201);
    }

    /**
     * Cập nhật thông tin người dùng
     */
    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role' => 'required|in:admin,user,customer',
            'phone' => 'nullable|string|max:20',
        ]);

        $updateData = [
            'name' => $request->name,
            'email' => $request->email,
            'role' => $request->role === 'user' ? 'customer' : $request->role,
            'phone' => $request->phone,
        ];

        if ($request->filled('password')) {
            $request->validate(['password' => 'min:6']);
            $updateData['password'] = Hash::make($request->password);
        }

        $user->update($updateData);

        return response()->json([
            'message' => 'Cập nhật người dùng thành công.',
            'user' => $user,
        ]);
    }

    /**
     * Xóa người dùng
     */
    public function destroy(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === 1 || $user->id === Auth::id()) {
            return response()->json([
                'error' => 'Không thể xóa tài khoản Quản trị viên chính này!',
            ], 403);
        }

        $user->delete();

        return response()->json(['message' => 'Xóa người dùng thành công.']);
    }
}
