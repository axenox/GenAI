BEGIN;
SET LOCAL search_path TO pg_temp;

CREATE TEMP TABLE exf_ai_workflow_run (
    oid uuid PRIMARY KEY,
    created_by_user_oid uuid,
    created_on timestamp,
    modified_by_user_oid uuid,
    modified_on timestamp,
    started_on timestamp,
    finished_on timestamp,
    workflow_alias text
);
CREATE TEMP TABLE exf_ai_workflow_run_step (
    ai_workflow_run_oid uuid,
    node_type text,
    cost numeric
);

INSERT INTO exf_ai_workflow_run VALUES
    ('00000000-0000-0000-0000-000000000001', '00000000-0000-0000-0000-000000000001',
     '2026-12-01 09:00', NULL, '2026-12-01 09:10', '2026-12-01 09:00', '2026-12-01 09:10', 'test.workflow'),
    ('00000000-0000-0000-0000-000000000002', '00000000-0000-0000-0000-000000000002',
     '2026-12-01 10:00', NULL, '2026-12-01 10:20', '2026-12-01 10:00', '2026-12-01 10:20', 'test.workflow'),
    ('00000000-0000-0000-0000-000000000003', NULL,
     '2026-12-01 11:00', NULL, '2026-12-01 11:00', '2026-12-01 11:00', NULL, 'test.workflow'),
    ('00000000-0000-0000-0000-000000000004', NULL,
     '2026-12-02 09:00', '00000000-0000-0000-0000-000000000004', '2026-12-02 09:05',
     '2026-12-02 09:00', '2026-12-02 09:05', 'test.workflow'),
    ('00000000-0000-0000-0000-000000000005', NULL,
     '2026-12-01 12:00', NULL, '2026-12-01 12:05', '2026-12-01 12:00', '2026-12-01 12:05', 'test.other');

INSERT INTO exf_ai_workflow_run_step VALUES
    ('00000000-0000-0000-0000-000000000001', 'agent', 2),
    ('00000000-0000-0000-0000-000000000001', 'tool', 4),
    ('00000000-0000-0000-0000-000000000001', 'workflow', 6),
    ('00000000-0000-0000-0000-000000000002', 'agent', 10),
    ('00000000-0000-0000-0000-000000000003', 'agent', 100);

\ir ../../../Install/Sql/PostgreSQL/Views/02_workflow_stats_per_day.sql
;
\ir ../../../Install/Sql/PostgreSQL/Views/02_workflow_stats_per_day.sql
;

DO $$
DECLARE
    stats record;
BEGIN
    IF (SELECT COUNT(*) FROM exf_ai_workflow_stats_per_day) <> 3 THEN
        RAISE EXCEPTION 'Expected separate groups by day and workflow';
    END IF;

    SELECT * INTO STRICT stats FROM exf_ai_workflow_stats_per_day
    WHERE date = '2026-12-01' AND workflow_alias = 'test.workflow';

    IF pg_typeof(stats.oid) <> 'uuid'::regtype
        OR pg_typeof(stats.created_by_user_oid) <> 'uuid'::regtype
        OR pg_typeof(stats.modified_by_user_oid) <> 'uuid'::regtype THEN
        RAISE EXCEPTION 'UUID column types must be preserved';
    END IF;
    IF stats.oid IS DISTINCT FROM '00000000-0000-0000-0000-000000000002'::uuid
        OR stats.created_by_user_oid IS DISTINCT FROM '00000000-0000-0000-0000-000000000002'::uuid
        OR stats.modified_by_user_oid IS NOT NULL
        OR stats.created_on IS DISTINCT FROM '2026-12-01 10:00'::timestamp
        OR stats.modified_on IS DISTINCT FROM '2026-12-01 10:20'::timestamp THEN
        RAISE EXCEPTION 'Unexpected representative UUIDs or audit timestamps';
    END IF;
    IF stats.count_runs IS DISTINCT FROM 2::bigint
        OR stats.avg_cost IS DISTINCT FROM 8::numeric
        OR stats.max_cost IS DISTINCT FROM 10::numeric
        OR stats.sum_cost IS DISTINCT FROM 16::numeric
        OR stats.avg_duration_minutes IS DISTINCT FROM 15::numeric
        OR stats.max_duration_minutes IS DISTINCT FROM 20::numeric THEN
        RAISE EXCEPTION 'Unexpected metrics: unfinished runs and workflow step costs must be excluded';
    END IF;

    SELECT * INTO STRICT stats FROM exf_ai_workflow_stats_per_day
    WHERE date = '2026-12-02' AND workflow_alias = 'test.workflow';
    IF stats.created_by_user_oid IS NOT NULL
        OR stats.modified_by_user_oid IS DISTINCT FROM '00000000-0000-0000-0000-000000000004'::uuid
        OR stats.count_runs IS DISTINCT FROM 1::bigint
        OR stats.sum_cost IS DISTINCT FROM 0::numeric
        OR stats.avg_cost IS DISTINCT FROM 0::numeric
        OR stats.max_cost IS DISTINCT FROM 0::numeric
        OR stats.avg_duration_minutes IS DISTINCT FROM 5::numeric THEN
        RAISE EXCEPTION 'Unexpected metrics or UUIDs for a run without steps';
    END IF;
END
$$;

ROLLBACK;
