---
title: Requirements
weight: 2
---

This package requires PHP 8.3+ and Laravel 12+.

Under the hood, this package uses [spatie/laravel-screenshot](https://github.com/spatie/laravel-screenshot) to generate the screenshots. By default, laravel-screenshot uses [Browsershot](https://spatie.be/docs/browsershot), which requires Node.js and a Chrome/Chromium binary.

You can find the Browsershot requirements [in its documentation](https://spatie.be/docs/browsershot/v4/requirements).

Chrome is not required when using [Takumi](/docs/laravel-og-image/v1/advanced-usage/using-takumi). That optional driver requires Takumi CLI 0.3.1 and templates with embedded or explicitly allowed local assets.
