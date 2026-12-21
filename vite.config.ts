import { createAppConfig } from '@nextcloud/vite-config'

export default createAppConfig({
	main: 'src/main.ts',
	public: 'src/public.ts',
}, {
	appName: 'cooknest',
	createEmptyCSSEntryPoints: true,
	extractLicenseInformation: false,
	thirdPartyLicense: false,
})
