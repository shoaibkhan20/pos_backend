<?php

namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    /**
     * All permissions matching your Flutter AppPermissions
     */
    private array $superAdminPermissions = [
        'dashboard.view',
        'pos.view', 'pos.create', 'pos.edit', 'pos.delete',
        'products.view', 'products.create', 'products.edit', 'products.delete',
        'order.view', 'order.create', 'order.edit', 'order.delete', 'order.list',
        'customers.view', 'customers.create', 'customers.edit', 'customers.delete',
        'suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.delete',
        'settings.view', 'settings.edit',
        'purchase.view', 'purchase.create', 'purchase.edit', 'purchase.delete',
        'expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete',
        'user_management.view', 'user_management.create', 'user_management.edit', 'user_management.delete',
        'user_management.users', 'user_management.roles',
        'user_management.create_user', 'user_management.edit_user', 'user_management.delete_user',
        'user_management.create_role', 'user_management.edit_role', 'user_management.delete_role',
    ];

    public function run(): void
    {
        // Step 1: Reset cached permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        // Step 2: Create all permissions
        foreach ($this->superAdminPermissions as $permissionName) {
            Permission::firstOrCreate([
                'name'       => $permissionName,
                'guard_name' => 'sanctum',
            ]);
        }
        $this->command->info('Permissions created: ' . count($this->superAdminPermissions));
        // Step 3: Create "Admin" role and assign ALL permissions
        $superAdminRole = Role::firstOrCreate([
            'name'       => 'Admin',
            'guard_name' => 'sanctum',
        ]);
        $superAdminRole->syncPermissions($this->superAdminPermissions);
        $this->command->info('Role created: Admin (with all permissions)');

        // Step 5: Create users and assign roles

        // First user = Owner → gets Admin role
        $shoaib = User::firstOrCreate(
            ['email' => 'muhammadshoaibk065@gmail.com'],
            [
                'name'     => 'Shoaib',
                'mobile'   => '12345678123',
                'cnic'     => '1234567894123',
                'password' => Hash::make('123456'),
            ]
        );
        $shoaib->syncRoles(['Admin']);
        $this->command->info('User seeded: Shoaib → Admin');
        // Also gets Admin (dev/team owner)
        $uzair = User::firstOrCreate(
            ['email' => 'muhammaduzair2542@gmail.com'],
            [
                'name'     => 'uzair',
                'mobile'   => '030012345671',
                'cnic'     => '12345-6789312-3',
                'password' => Hash::make('123456'),
            ]
        );
        $uzair->syncRoles(['Admin']);
        $this->command->info('User seeded: Uzair → Admin');
        // 🧑‍💼 Cashier role users
        $shahnawaz = User::firstOrCreate(
            ['email' => 'shahnawaznaveed261@gmail.com'],
            [
                'name'     => 'Shahnawaz',
                'mobile'   => '03001234531',
                'cnic'     => '12345-6789012-3',
                'password' => Hash::make('123456'),
            ]
        );
        $shahnawaz->syncRoles(['Admin']);
        $this->command->info('User seeded: Shahnawaz → Admin');
        $shahzaib = User::firstOrCreate(
            ['email' => 'shahzaib.mehfooz175@gmail.com'],
            [
                'name'     => 'Shahzaib',
                'mobile'   => '03001223531',
                'cnic'     => '12345-6349012-3',
                'password' => Hash::make('123456'),
            ]
        );
        $shahzaib->syncRoles(['Admin']);
        $this->command->info('User seeded: Shahzaib → Admin');
    }
}