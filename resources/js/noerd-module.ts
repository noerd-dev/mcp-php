import type { NoerdModuleApi } from '@noerd/react/runtime'

export default function registerMcp(api: NoerdModuleApi): void {
    api.pages.registerGlob(import.meta.glob('./pages/**/*.tsx'), { prefix: 'noerd-mcp' })
}
