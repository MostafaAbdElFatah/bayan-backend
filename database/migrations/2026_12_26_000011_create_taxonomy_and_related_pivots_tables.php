<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('category_assignments', function (Blueprint $table): void {
            $table->string('categorizable_type', 64);
            $table->unsignedBigInteger('categorizable_id');
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['categorizable_type', 'categorizable_id', 'category_id'], 'category_assignments_primary');
            $table->index(['category_id', 'categorizable_type', 'categorizable_id'], 'category_assignments_category_morph_index');
        });

        Schema::create('question_tags', function (Blueprint $table): void {
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['question_id', 'tag_id']);
            $table->index(['tag_id', 'question_id']);
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement(<<<'SQL'
                CREATE TABLE related_questions (
                    question_id integer not null,
                    related_question_id integer not null,
                    created_at datetime null,
                    updated_at datetime null,
                    primary key (question_id, related_question_id),
                    foreign key (question_id) references questions (id) on delete cascade,
                    foreign key (related_question_id) references questions (id) on delete cascade,
                    constraint related_questions_ordered_pair_check check (question_id < related_question_id)
                )
            SQL);

            Schema::table('related_questions', function (Blueprint $table): void {
                $table->index(['related_question_id', 'question_id']);
            });

            return;
        }

        Schema::create('related_questions', function (Blueprint $table): void {
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('related_question_id')->constrained('questions')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['question_id', 'related_question_id']);
            $table->index(['related_question_id', 'question_id']);
        });

        if (in_array($driver, ['pgsql', 'mysql', 'mariadb'], true)) {
            DB::statement(
                'ALTER TABLE related_questions ADD CONSTRAINT related_questions_ordered_pair_check CHECK (question_id < related_question_id)',
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('related_questions');
        Schema::dropIfExists('question_tags');
        Schema::dropIfExists('category_assignments');
    }
};
