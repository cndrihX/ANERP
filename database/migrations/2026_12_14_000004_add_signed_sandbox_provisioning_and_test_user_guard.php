<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('portal_provisioning_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_id', 128)->unique();
            $table->string('portal_subject', 191)->index();
            $table->string('portal_company_ref', 191)->index();
            $table->char('payload_sha256', 64);
            $table->unsignedBigInteger('signed_at');
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_sandbox_user')->default(false)->index();
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // A .test account is a preview identity. It must never be attached to
        // a live tenant, even when membership is written outside Laravel.
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION public.anerp_reject_test_user_live_membership()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
DECLARE
    company_is_sandbox boolean;
    member_is_sandbox_user boolean;
    member_email text;
BEGIN
    SELECT c.is_sandbox, u.is_sandbox_user, u.email
      INTO company_is_sandbox, member_is_sandbox_user, member_email
      FROM public.companies c
      JOIN public.users u ON u.id = NEW.user_id
     WHERE c.id = NEW.company_id;

    IF FOUND
       AND COALESCE(company_is_sandbox, false) = false
       AND (
           COALESCE(member_is_sandbox_user, false) = true
           OR EXISTS (
               SELECT 1
                 FROM public.companies preview
                WHERE COALESCE(preview.is_sandbox, false) = true
                  AND lower(preview.preview_domain) = lower(split_part(COALESCE(member_email, ''), '@', 2))
           )
       ) THEN
        RAISE EXCEPTION 'A .test user cannot be associated with a live company.'
            USING ERRCODE = '23514',
                  CONSTRAINT = 'anerp_test_user_live_company_guard';
    END IF;

    RETURN NEW;
END;
$function$;

DROP TRIGGER IF EXISTS anerp_test_user_live_membership_guard ON public.company_user;
CREATE TRIGGER anerp_test_user_live_membership_guard
BEFORE INSERT OR UPDATE OF company_id, user_id ON public.company_user
FOR EACH ROW EXECUTE FUNCTION public.anerp_reject_test_user_live_membership();

CREATE OR REPLACE FUNCTION public.anerp_reject_test_email_on_live_memberships()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
BEGIN
    IF COALESCE(NEW.is_sandbox_user, false)
       AND lower(split_part(COALESCE(NEW.email, ''), '@', 2)) NOT LIKE '%.test' THEN
        RAISE EXCEPTION 'A sandbox preview identity must retain its allocated .test email domain.'
            USING ERRCODE = '23514',
                  CONSTRAINT = 'anerp_test_user_live_company_guard';
    END IF;

    IF TG_OP = 'UPDATE'
       AND COALESCE(OLD.is_sandbox_user, false)
       AND NOT COALESCE(NEW.is_sandbox_user, false) THEN
        RAISE EXCEPTION 'A sandbox preview identity marker cannot be removed.'
            USING ERRCODE = '23514',
                  CONSTRAINT = 'anerp_test_user_live_company_guard';
    END IF;

    IF COALESCE(NEW.is_sandbox_user, false)
       AND EXISTS (
           SELECT 1
             FROM public.company_user cu
             JOIN public.companies c ON c.id = cu.company_id
            WHERE cu.user_id = NEW.id
              AND COALESCE(c.is_sandbox, false) = false
       ) THEN
        RAISE EXCEPTION 'A .test user cannot be associated with a live company.'
            USING ERRCODE = '23514',
                  CONSTRAINT = 'anerp_test_user_live_company_guard';
    END IF;

    RETURN NEW;
END;
$function$;

DROP TRIGGER IF EXISTS anerp_test_email_live_membership_guard ON public.users;
CREATE TRIGGER anerp_test_email_live_membership_guard
BEFORE INSERT OR UPDATE OF email, is_sandbox_user ON public.users
FOR EACH ROW EXECUTE FUNCTION public.anerp_reject_test_email_on_live_memberships();

CREATE OR REPLACE FUNCTION public.anerp_reject_live_company_with_test_users()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
BEGIN
    IF COALESCE(NEW.is_sandbox, false) = false
       AND COALESCE(OLD.is_sandbox, false) = true
       AND EXISTS (
           SELECT 1
             FROM public.company_user cu
             JOIN public.users u ON u.id = cu.user_id
            WHERE cu.company_id = NEW.id
              AND (
                  COALESCE(u.is_sandbox_user, false) = true
                  OR lower(split_part(COALESCE(u.email, ''), '@', 2)) = lower(COALESCE(NEW.preview_domain, ''))
              )
       ) THEN
        RAISE EXCEPTION 'A company with .test members cannot be promoted to a live company.'
            USING ERRCODE = '23514',
                  CONSTRAINT = 'anerp_test_user_live_company_guard';
    END IF;

    RETURN NEW;
END;
$function$;

DROP TRIGGER IF EXISTS anerp_live_company_test_user_guard ON public.companies;
CREATE TRIGGER anerp_live_company_test_user_guard
BEFORE UPDATE OF is_sandbox ON public.companies
FOR EACH ROW EXECUTE FUNCTION public.anerp_reject_live_company_with_test_users();
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS anerp_live_company_test_user_guard ON public.companies;
DROP TRIGGER IF EXISTS anerp_test_email_live_membership_guard ON public.users;
DROP TRIGGER IF EXISTS anerp_test_user_live_membership_guard ON public.company_user;
DROP FUNCTION IF EXISTS public.anerp_reject_live_company_with_test_users();
DROP FUNCTION IF EXISTS public.anerp_reject_test_email_on_live_memberships();
DROP FUNCTION IF EXISTS public.anerp_reject_test_user_live_membership();
SQL);
        }

        Schema::dropIfExists('portal_provisioning_requests');
        if (Schema::hasColumn('users', 'is_sandbox_user')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_sandbox_user');
            });
        }
    }
};
