app_name=cooknest
build_dir=$(CURDIR)/build
release_dir=$(build_dir)/$(app_name)
version=$(shell grep -oP '(?<=<version>)[^<]+' appinfo/info.xml)

.PHONY: all build release clean test

all: build

build:
	npm ci
	npm run build
	composer install --no-dev --prefer-dist --optimize-autoloader

test:
	composer install
	php tests/smoke.php
	vendor/bin/phpunit -c tests/phpunit.xml
	npx vue-tsc --noEmit

# Creates build/cooknest-<version>.tar.gz ready to unpack into custom_apps/
release: build
	rm -rf $(build_dir)
	mkdir -p $(release_dir)
	cp -r appinfo css img js l10n lib templates vendor LICENSE README.md $(release_dir)/
	find $(release_dir)/js -name '*.map' -delete
	find $(release_dir)/vendor -mindepth 3 -maxdepth 3 \( -name .git -o -name samples -o -name tests -o -name doc -o -name docs \) -exec rm -rf {} +
	tar -czf $(build_dir)/$(app_name)-$(version).tar.gz -C $(build_dir) $(app_name)
	@echo "Release: $(build_dir)/$(app_name)-$(version).tar.gz"

clean:
	rm -rf $(build_dir) js css node_modules vendor
