<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();          // CBE, AWASH, BOA, DASHEN
            $table->string('name');
            $table->string('ownership', 32);                // State-owned / Private
            $table->string('website')->nullable();
            $table->timestamps();
        });

        // One row per annual report PDF that was collected.
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained()->cascadeOnDelete();
            $table->string('fiscal_year', 7);               // e.g. 2023/24
            $table->date('period_start');
            $table->date('period_end');                     // Ethiopian FY ends 30 June
            $table->char('currency', 3)->default('ETB');
            $table->string('file_name');
            $table->string('source_url', 512);
            $table->unsignedInteger('page_count')->default(0);
            $table->timestamps();
            $table->unique(['bank_id', 'fiscal_year']);
        });

        // One row per bank, fiscal year and metric. Values are stored twice:
        // as printed in the report (reported_value x reported_unit) and
        // normalised to whole Birr (value), so banks reporting in Birr and in
        // Birr'000 can be compared safely.
        Schema::create('financial_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained()->cascadeOnDelete();
            $table->string('fiscal_year', 7);
            $table->date('period_end');
            $table->string('metric_key', 48);
            $table->decimal('value', 22, 2);                // whole Birr
            $table->char('currency', 3)->default('ETB');
            $table->unsignedBigInteger('reported_value');   // as printed
            $table->unsignedInteger('reported_unit');       // 1 = Birr, 1000 = Birr'000
            $table->string('scope', 16)->default('Bank');   // Bank / Consolidated
            $table->foreignId('source_report_id')->constrained('reports')->cascadeOnDelete();
            $table->unsignedInteger('source_page');
            $table->string('source_column', 32)->default('current'); // or prior_year_comparative
            $table->string('note', 512)->nullable();
            $table->timestamps();
            $table->unique(['bank_id', 'fiscal_year', 'metric_key']);
            $table->index('metric_key');
        });

        // Text of the reports split into chunks for retrieval (RAG).
        Schema::create('document_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->unsignedSmallInteger('chunk_index');
            $table->text('content');
            $table->longText('embedding')->nullable();      // JSON float array from Gemini
            $table->timestamps();
            $table->index(['report_id', 'page']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE document_chunks ADD FULLTEXT fulltext_content (content)');
        }

        // Audit trail of chatbot questions and the sources used in each answer.
        Schema::create('chat_logs', function (Blueprint $table) {
            $table->id();
            $table->text('question');
            $table->longText('answer')->nullable();
            $table->json('sources')->nullable();
            $table->string('status', 16);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_logs');
        Schema::dropIfExists('document_chunks');
        Schema::dropIfExists('financial_metrics');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('banks');
    }
};
