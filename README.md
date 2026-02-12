# Lift Waiting Counter (Camera Rules)

This CLI app calculates how many people are **really waiting for the lift** using camera counts and configurable dependency rules.

## Problem Summary

Each camera reports an integer count what represents people in its view.  
Not all people in the overall room are waiting, so we only include a camera’s count if its **rule** says it should be counted.

A rule may depend on:
- the **raw count** of another camera, and/or
- whether another camera is **counted**

## Key Idea

We model each camera as:

- `cameraId => RuleExpr`

Then we compute:
1) `counted[cameraId]` for each camera – true or false
2) `totalWaiting = sum(counts[cameraId])` for cameras where `counted[cameraId] === true`

## Rules

Rules are built via small helper functions, e.g.

- `Rule::always()` - camera is always counted unconditionally.
- `Rule::countAtLeast('A', 3)` - counted only if raw `count(A) >= 3`.
- `Rule::isCounted('B')` - counted only if camera `B` is counted.
- `Rule::allOf(...)` - all nested rules must be true.
- `Rule::anyOf(...)` - at least one nested rule must be true.

Example:

```php
return new Scenario([
  'A' => Rule::always(),
  'B' => Rule::countAtLeast('A', 1),
  'C' => Rule::countAtLeast('A', 3),
  'E' => Rule::allOf(
      Rule::isCounted('B'),
      Rule::countAtLeast('B', 2),
  ),
]);
```

Adding a new camera or scenario is just adding config lines, not new camera classes.

## Algorithm

The camera dependencies form a directed graph:
- a camera is a node
- rule references are edges — for example, camera A depends on camera B

To compute `isCounted(cameraId)` we use:
- DFS recursion over dependencies
- memoization to avoid recalculating cameras
- cycle detection to reject invalid configs

If a cycle exists (A depends on B counted, B depends on A counted), the evaluator throws an exception.

## Complexity

Let’s assume that:
- N = number of cameras
- E = number of dependency references across all rules

So, each camera is evaluated once and each dependency is visited once:
- Time complexity: `O(N + E)`
- Memory complexity: `O(N)` due to memo and recursion stack

## Project Structure

`src/Domain.php`. Core domain classes: 
- `Scenario` - stores mapping `cameraId => rule` and scenario configuration.
- `RuleExpr` - rule interface to define each implementation separately which decides whether a camera is counted.
- `Evaluator` - computes `counted[]` and final total using DFS, memoization and cycle detection.
- `Context` - passed into rules to expose `countOf()` and `isCounted()`.

`app.php` - CLI runner that prompts for counts and prints total and per camera status.

`tests.php` - Minimal tests to cover specific scenarios. 

## Run (CLI)

```bash
php app.php af
php app.php simple
```

## Run Tests

```bash
php tests.php
```

## Notes

- Missing counts are treated as 0 to keep CLI input simple.
- Cameras are assumed to cover no overlap or no deduplication.