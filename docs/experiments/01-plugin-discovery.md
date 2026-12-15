# Experiment 01 — Automatic Strategy / Plugin Discovery

## Question
Can a new pricing strategy be added without editing the central registry or calculator?

## Requirement
- Add a class implementing `PricingStrategyInterface`.
- Framework discovers/registers it automatically.
- Strategy can be enabled/disabled through configuration.
- Duplicate strategy identifiers fail fast.
- Ordering/priority is deterministic.

## Symfony
- Define a PHP attribute such as `#[AsPricingStrategy]`.
- Use autoconfiguration or a compiler pass to tag services.
- Inject a tagged iterator into `PricingEngine`.
- Validate duplicate identifiers at container compilation.
- Test configuration-based exclusion.

## Laravel
- Register through a service provider.
- Implement class discovery or an explicit manifest.
- Tag strategy bindings in the container.
- Build registry from tagged services.
- Validate duplicate identifiers during application boot.
- Test configuration-based exclusion.

## Tests
- Add strategy without editing `PricingEngine`.
- Disable strategy without deleting its class.
- Duplicate identifier fails clearly.
- Stable ordering.
- Measure compile/boot cost.
- Diagnose missing strategy.

## Compare
Compile-time discovery vs provider/runtime registration, configuration ergonomics, failure timing, debugging and package/plugin suitability.
