# Customization Experiments

**Run only after all Week 0–6 baseline features pass.**

For each experiment:
1. Create a dedicated Git branch.
2. Write expected behavior before coding.
3. Implement equivalent outcome in Symfony and Laravel.
4. Add automated tests.
5. Record configuration changes separately from application code.
6. Record framework knowledge required, debugging effort and limitations.
7. Keep experiments isolated from baseline or merge only if intentionally adopted.

| # | Experiment | Main extension point |
|---|---|---|
| 01 | Automatic strategy/plugin discovery | Compiler Pass/autoconfiguration vs Service Provider/container tags |
| 02 | Service decoration | Symfony decoration vs Laravel binding/decorator |
| 03 | Workflow customization | Symfony Workflow vs State Pattern/package |
| 04 | Message pipeline | Messenger middleware vs Job middleware |
| 05 | Validation extension | Custom Constraint/Validator vs custom Rule/Form Request |
| 06 | Runtime implementation selection | Service Locator/named alias vs contextual/scoped binding |
| 07 | Long-running worker lifecycle | Messenger reset/lifecycle vs queue worker/scoped services |
| 08 | Reusable audit component | Symfony Bundle vs Laravel Package |

Each experiment must answer:
- What is native?
- What requires custom code?
- When does configuration take effect?
- How is failure surfaced?
- How is it tested?
- What are the operational/upgrade risks?
- Which approach is preferable under which constraints?
