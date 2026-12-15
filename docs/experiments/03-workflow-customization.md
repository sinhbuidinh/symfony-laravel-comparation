# Experiment 03 — Workflow Customization & Dynamic Transitions

## Question
How easily can workflow rules be configured, extended, validated and visualized?

## Requirement
- Add `WAITING_FOR_PARTS`.
- Manager can move order to `ON_HOLD`.
- Mechanic cannot approve.
- Guard requires all required parts available.
- Record transition metadata.

## Symfony
- Configure places and transitions in Workflow.
- Implement guards.
- Listen to workflow events.
- Inspect marking store and metadata.
- Test multiple workflows if repair and payment lifecycles are separated.

## Laravel
- Extend the custom State Pattern.
- Implement transition registry and guard interface.
- Optionally evaluate a maintained state-machine package separately.
- Keep authorization and domain invariants in correct layers.

## Tests
- Valid/invalid transition matrix.
- Guard rejection.
- Role restriction.
- New state does not require unrelated state changes.
- Persisted state rehydrates correctly.
- Historical records remain readable.

## Compare
Declarative configuration vs code-driven state model, visualization, guard composition and runtime flexibility.
