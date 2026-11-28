#!/bin/bash
# Install the fixture module Yireo_AdditionalEndpointsGraphQlTestFixture and enable Hyva_GraphqlTokens, needed by the Playwright tests (never in production)
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-additional-endpoints-graph-ql-test-fixture path "$MODULE_DIR/Test/Fixture/AdditionalEndpointsGraphQlTestFixture"
composer show yireo/magento2-additional-endpoints-graph-ql-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-additional-endpoints-graph-ql-test-fixture:@dev
bin/magento module:enable Yireo_AdditionalEndpointsGraphQlTestFixture
if composer show hyva-themes/magento2-graphql-tokens >/dev/null 2>&1; then
  bin/magento module:enable Hyva_GraphqlTokens
fi
