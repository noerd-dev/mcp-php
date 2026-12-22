import { useState } from 'react'
import ProfilePage from '@noerd/react/components/profile/ProfilePage'
import ProfileSection from '@noerd/react/components/profile/ProfileSection'
import Button from '@noerd/react/components/ui/Button'
import { useCustomPage, type CustomPageProps } from '@noerd/react/hooks'
import { __, copyText } from '@noerd/react/runtime'

interface Module {
    key: string
    label: string
    description: string | null
}

interface Connector {
    clientId: string
    name: string
    lastUsedAt: string | null
}

interface Props {
    url: string
    access: 'none' | 'read' | 'write'
    modules: Module[]
    connectors: Connector[]
    custom: CustomPageProps<'disconnect'>
}

export default function McpConnectors({ url, access, modules, connectors, custom }: Props) {
    const [copied, setCopied] = useState(false)
    const page = useCustomPage(custom)

    async function copy(): Promise<void> {
        if (!(await copyText(url))) {
            return
        }

        setCopied(true)
        setTimeout(() => setCopied(false), 1500)
    }

    return (
        <ProfilePage title={__('My MCP Connectors')}>
            <div className="space-y-6">
                <ProfileSection
                    title={__('MCP address')}
                    description={__(
                        'Add this address as a connector in your AI assistant (e.g. Claude → Settings → Connectors). You sign in with your account; the assistant then works with your permissions in the company you have selected here — when it switches to another of your companies, the application follows.',
                    )}
                >
                    <div className="mt-3 flex items-center gap-2">
                        <code className="truncate rounded bg-zinc-50 px-2 py-1 text-xs text-zinc-700">{url}</code>
                        <button type="button" className="text-xs text-zinc-500 hover:text-zinc-900" onClick={() => void copy()}>
                            {copied ? __('Copied') : __('Copy')}
                        </button>
                    </div>

                    {access !== 'write' && (
                        <p className="mt-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            {access === 'none'
                                ? __('You may not use MCP in this company. Ask an administrator for the permission.')
                                : __('In this company an assistant may only read, not change anything.')}
                        </p>
                    )}

                    {modules.length > 0 && (
                        <ul className="mt-3 divide-y divide-zinc-100 rounded-md border border-zinc-200">
                            {modules.map((module) => (
                                <li key={module.key} className="px-4 py-3">
                                    <div className="font-medium text-zinc-900">{module.label}</div>
                                    {module.description && <div className="mt-0.5 text-sm text-zinc-600">{module.description}</div>}
                                </li>
                            ))}
                        </ul>
                    )}
                </ProfileSection>

                <ProfileSection title={__('Connected clients')}>
                    <ul className="mt-3 divide-y divide-zinc-100 rounded-md border border-zinc-200">
                        {connectors.map((connector) => (
                            <li key={connector.clientId} className="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                <div className="min-w-0">
                                    <div className="font-medium text-zinc-900">{connector.name}</div>
                                    {connector.lastUsedAt && (
                                        <div className="mt-0.5 text-xs text-zinc-500">{__('Last used :date', { date: connector.lastUsedAt })}</div>
                                    )}
                                </div>
                                {page.disconnect.available && (
                                    <Button variant="secondary" loading={page.disconnect.processing} onClick={() => void page.disconnect.run({ client_id: connector.clientId })}>
                                        {__('Disconnect')}
                                    </Button>
                                )}
                            </li>
                        ))}
                        {connectors.length === 0 && <li className="px-4 py-4 text-sm text-zinc-500">{__('You have not connected any client yet.')}</li>}
                    </ul>
                </ProfileSection>
            </div>
        </ProfilePage>
    )
}
