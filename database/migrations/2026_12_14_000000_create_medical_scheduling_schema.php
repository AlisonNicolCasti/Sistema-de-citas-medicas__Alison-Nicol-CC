<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->enum('role', ['administrador', 'recepcionista', 'profesional', 'paciente'])->index();
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('admin_locks', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
        });
        \Illuminate\Support\Facades\DB::table('admin_locks')->insert([['id' => 1], ['id' => 2]]);
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('document_type', 12);
            $table->string('document_number', 32);
            $table->string('name', 150);
            $table->string('email', 190);
            $table->string('phone', 32)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['document_type', 'document_number']);
        });
        Schema::create('specialties', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('professionals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('registration', 40)->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('professional_specialty', function (Blueprint $table): void {
            $table->foreignId('professional_id')->constrained()->restrictOnDelete();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->primary(['professional_id', 'specialty_id']);
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('professional_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['professional_id', 'active', 'starts_at', 'ends_at']);
        });
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('professional_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['pendiente', 'confirmada', 'cancelada', 'atendida', 'no_asistio']);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
            $table->index(['professional_id', 'status', 'starts_at', 'ends_at']);
            $table->index(['patient_id', 'status', 'starts_at', 'ends_at']);
        });
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 60);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id', 'id']);
        });
        Schema::create('identity_challenges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->char('code_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['identity_challenges', 'audit_events', 'appointments', 'schedules',
            'professional_specialty', 'professionals', 'specialties', 'patients', 'admin_locks', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
