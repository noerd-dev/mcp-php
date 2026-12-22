import { useState, type ReactNode } from 'react'
import { Head } from '@inertiajs/react'
import AuthShell from '@noerd/react/components/auth/AuthShell'
import Button from '@noerd/react/components/ui/Button'
import AuthLayout from '@noerd/react/components/auth/AuthLayout'
import { __ } from '@noerd/react/runtime'

/** Native forms: the answer redirects to the client, which no request of the page could follow. */
export default function Authorize({
    title,
    account,
    redirectUri,
    scopes,
    fields,
    urls,
}: {
    title: string
    account: string
    redirectUri: string | null
    scopes: string[]
    fields: Record<string, string>
    urls: { approve: string; deny: string }
}) {
    const [sending, setSending] = useState(false)
    const hidden = Object.entries(fields).map(([name, value]) => <input key={name} type="hidden" name={name} value={value} />)

    return (
        <>
            <Head title={title} />

            <AuthShell title={title} description={__('This application will work with your data as you, with your permissions.')}>
                <div className="space-y-6 text-sm text-gray-700">
                    <div>
                        <p className="text-gray-500">{__('Signed in as')}</p>
                        <p className="font-medium">{account}</p>
                    </div>

                    {scopes.length > 0 && (
                        <ul className="list-disc space-y-1 pl-5">
                            {scopes.map((scope) => (
                                <li key={scope}>{scope}</li>
                            ))}
                        </ul>
                    )}

                    {redirectUri && <p className="break-all text-xs text-gray-500">{__('You will be redirected to :uri', { uri: redirectUri })}</p>}

                    <div className="flex gap-3">
                        <form method="post" action={urls.deny} className="flex-1" onSubmit={() => setSending(true)}>
                            <input type="hidden" name="_method" value="DELETE" />
                            {hidden}
                            <Button type="submit" variant="secondary" className="w-full justify-center" busy={sending}>
                                {__('Deny')}
                            </Button>
                        </form>
                        <form method="post" action={urls.approve} className="flex-1" onSubmit={() => setSending(true)}>
                            {hidden}
                            <Button type="submit" className="w-full justify-center" busy={sending}>
                                {__('Allow')}
                            </Button>
                        </form>
                    </div>
                </div>
            </AuthShell>
        </>
    )
}

Authorize.layout = (child: ReactNode) => <AuthLayout>{child}</AuthLayout>
