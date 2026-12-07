# Contributing

Contributions are welcome. This project accepts pull requests on [GitHub].

This project adheres to a [code of conduct]. By participating in this project and its community, you are expected to uphold this code.

## Communication channels

You can find help and discussion in the following places:

* GitHub Issues: <https://github.com/ramsey/identifier/issues>

## Reporting bugs

Report bugs using the project's [issue tracker][issues].

⚠️ _**ATTENTION!!!** DO NOT include passwords or other sensitive information in your bug report._

When submitting a bug report, please include enough information to reproduce the bug. A good bug report includes the following sections:

* **Description**

  Provide a short and clear description of the bug.

* **Steps to reproduce**

  Provide steps to reproduce the behavior you are experiencing. Please try to keep this as short as possible. If able, create a reproducible script outside of any framework you are using. This will help us to quickly debug the issue.

* **Expected behavior**

  Provide a short and clear description of what you expect to happen.

* **Screenshots or output**

  If applicable, add screenshots or program output to help explain your problem.

* **Environment details**

  Provide details about the system where you're using this package, such as PHP version and operating system.

* **Additional context**

  Provide any additional context that may help us debug the problem.

## Fixing bugs

This project welcomes pull requests to fix bugs!

If you see a bug report that you'd like to fix, please feel free to do so. Following the directions and guidelines described in the "Adding New Features" section below, you may create bugfix branches and send pull requests.

## Adding new features

If you have an idea for a new feature, it's a good idea to check out the [issues] or active [pull requests] first to see if anyone is already working on the feature. If not, feel free to submit an issue first, asking whether the feature is beneficial to the project. This will save you from doing a lot of development work only to have your feature rejected. We don't enjoy rejecting your hard work, but some features don't fit with the goals of the project.

When you do begin working on your feature, here are some guidelines to consider:

* Your pull request description should clearly detail the changes you have made. We will use this description to update the CHANGELOG. If there is no description, or it does not adequately describe your feature, we may ask you to update the description.
* ramsey/identifier follows a superset of the **[PER-CS coding standard][per-cs]**. Please ensure your code does, too. _Hint: run `composer lint` to check._
* Please **write tests** for any new features you add.
* Please **ensure that tests pass** before submitting your pull request. ramsey/identifier automatically runs tests for pull requests. However, running the tests locally will help save time. _Hint: run `composer test`._
* **Use topic/feature branches.** Please do not ask to pull from your main branch.
  * For more information, see "[Understanding the GitHub flow][gh-flow]."
* **Submit one feature per pull request.** If you have multiple features you wish to submit, please break them into separate pull requests.
* **Write good commit messages.** This project follows the [Conventional Commits] specification and uses Git hooks to ensure all commits follow this standard. Running `composer install` will set up the Git hooks, so when you run `git commit`, you'll be prompted to create a commit using the Conventional Commits rules.

## Developing

To develop this project, you will need [PHP] 8.3 or greater and [Composer].

After cloning this repository locally, execute the following commands:

```bash
cd /path/to/repository
composer install
```

Now, you are ready to develop!

### Tooling

This project uses [CaptainHook] to validate all staged changes prior to commit.

### Coding standards

This project follows a superset of [PER-CS] coding standards, enforced by [PHP_CodeSniffer].

CaptainHook will run coding standards checks as part of the Git pre-commit hook.

You may lint the codebase manually using the following commands:

```bash
# Lint
composer lint

# Attempt to auto-fix coding standards issues
composer fix
```

### Static analysis

This project uses [PHPStan] to perform static analysis of PHP code.

CaptainHook will run static analysis checks as part of the Git pre-push hook.

You may run static analysis manually with the following command:

```bash
composer analyze
```

### Running tests

The following must pass before we will accept a pull request. If this does not pass, it will result in a complete build failure. Before you can run this, be sure to `composer install`.

To run all the tests and coding standards checks, execute the following from the command line, while in the project root directory:

```bash
composer test
```

CaptainHook will automatically run all tests before pushing to the remote repository.

### Mutation testing

This project uses [Infection] to perform mutation testing, which checks that the tests detect small changes made to the code. GitHub Actions runs mutation tests for pull requests.

You may run mutation tests manually with the following command:

```bash
composer mutation
```

### Benchmarks

This project uses [PHPBench] to measure how long it takes to create identifiers, to make them from existing values, to convert and compare them, and to read their fields. The benchmarks are in `tests/bench/`, and GitHub Actions runs them for pull requests.

You may run the benchmarks manually with the following commands:

```bash
# Show an aggregate report in the console
composer bench

# Write an HTML report to build/bench/
composer bench-html

# Run only the benchmark classes whose names match
composer bench -- --filter=UlidConversionBench
```

A whole run takes several minutes, because PHPBench starts a new PHP process for each iteration of each subject.

`phpbench.json` fixes the PHP settings of a run, so that two runs measure the same thing: Xdebug is off, OPcache is on, and the just-in-time compiler is off. Two profiles change those settings. Composer has a `--profile` option of its own, so run PHPBench directly to use one:

```bash
# With the just-in-time compiler on
vendor/bin/phpbench run --report=aggregate --profile=jit

# With OPcache off
vendor/bin/phpbench run --report=aggregate --profile=no_opcache
```

Each benchmark class sets its own revolutions and warm-up with attributes, and shows its times in microseconds with three decimals, so `0.385μs` reads as 385 nanoseconds. PHPBench times a whole iteration in microseconds, so a subject that times one call needs at least 1,000 revolutions for the last of those decimals to mean anything. `CalibrationBench` has a subject that does nothing; its time is about what PHPBench adds to every subject for one revolution, and a subject that has parameters gets slightly more.

#### Comparing with a baseline

To see what a change does to the times, store a baseline before you make the change, and compare with it afterward:

```bash
# Before the change: run the benchmarks and store the results as the baseline
composer bench-baseline

# After the change: run the benchmarks and show each result beside the baseline's
composer bench-compare
```

PHPBench keeps the baseline in `.phpbench/`, which Git ignores. Both commands accept `--filter`. The newest stored run is the baseline, so `composer bench-baseline` with `--filter` replaces a whole baseline with one of the matching classes alone. Compare runs made on the same machine, with little else running on it.

## Releasing

The changelog follows [Keep a Changelog]. As changes land, they go under the `## [Unreleased]` heading at the top of `CHANGELOG.md`. Before tagging a release, rename that heading to `## [X.Y.Z] - YYYY-MM-DD` and give it a link reference at the end of the file. The first release has no earlier tag to compare with, so it links to the commits up to its tag:

```markdown
[1.0.0]: https://github.com/ramsey/identifier/commits/1.0.0/
```

Every later release links to the comparison with the previous tag:

```markdown
[1.1.0]: https://github.com/ramsey/identifier/compare/1.0.0...1.1.0
```

After tagging, add a new, empty `## [Unreleased]` heading at the top and point its reference at the commits since the release:

```markdown
[unreleased]: https://github.com/ramsey/identifier/compare/1.1.0...HEAD
```

[captainhook]: https://github.com/CaptainHookPhp/captainhook
[code of conduct]: CODE_OF_CONDUCT.md
[composer]: https://getcomposer.org
[conventional commits]: https://www.conventionalcommits.org/
[gh-flow]: https://guides.github.com/introduction/flow/
[github]: https://github.com/ramsey/identifier
[infection]: https://infection.github.io
[issues]: https://github.com/ramsey/identifier/issues
[keep a changelog]: https://keepachangelog.com/en/1.1.0/
[per-cs]: https://www.php-fig.org/per/coding-style/
[php]: https://www.php.net
[php_codesniffer]: https://github.com/PHPCSStandards/PHP_CodeSniffer
[phpbench]: https://github.com/phpbench/phpbench
[phpstan]: https://github.com/phpstan/phpstan
[pull requests]: https://github.com/ramsey/identifier/pulls
