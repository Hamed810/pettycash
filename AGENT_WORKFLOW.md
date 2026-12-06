# AGENT_WORKFLOW.md — Pettycash Agent Workflow

Repository-wide agent workflow rules. Product and requirement authority remains
`.specify/memory/constitution.md`, the active feature `spec.md`/`plan.md`/`tasks.md`,
and approved contracts. This file governs how agents record decisions; it does not
restate unrelated project rules.

## Feature Decision Governance — Spec Kit Only

1. Never create standalone decision documents such as `DECISION.md`, `DECISIONS.md`,
   or feature-specific ADR files.
2. Never create a parallel product-decision register.
3. All feature-scoped unresolved product decisions MUST go through `/speckit.clarify`.
4. Clarification outcomes MUST be recorded in the feature's canonical `spec.md`
   Clarifications section.
5. Approved technical and architectural decisions MUST be documented in the
   appropriate section of the feature's `plan.md`.
6. Implementation tasks MUST reflect approved decisions and dependencies in `tasks.md`.
7. Bug decisions and evidence MUST remain within the established Spec Kit bug workflow.
8. Do not append new feature-specific product decisions to `DECISION_REGISTER.md`.
9. Existing management documents and historical decision records MUST NOT be deleted
   or rewritten without explicit authorization.
10. Never infer owner approval from agent reports, implementation progress, or
    technical test results.
11. If Spec Kit has no suitable canonical location for a required decision, stop and
    ask the product owner. Never create a parallel document.