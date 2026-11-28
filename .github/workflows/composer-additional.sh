# The Playwright tests need the fixture module Yireo_AdditionalEndpointsGraphQlTestFixture, which creates catalog and CMS data
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Test/Fixture/AdditionalEndpointsGraphQlTestFixture
  composer require -n -- yireo/magento2-additional-endpoints-graph-ql:@dev yireo/magento2-additional-endpoints-graph-ql-test-fixture:@dev
  ;;
esac
