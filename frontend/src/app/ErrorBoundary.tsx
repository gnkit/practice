import { Component, type ErrorInfo, type ReactNode } from 'react'
import i18n from '@/i18n'
import { Button } from '@/components/ui/button'

interface Props {
  children: ReactNode
}

interface State {
  failed: boolean
}

/**
 * Last-resort UI boundary: a rendering error must degrade to a reloadable
 * screen, never a blank page. React Query and the router stay outside so a
 * reload is safe and in-flight mutations are not repeated by the boundary.
 */
export class AppErrorBoundary extends Component<Props, State> {
  state: State = { failed: false }

  static getDerivedStateFromError(): State {
    return { failed: true }
  }

  componentDidCatch(error: Error, info: ErrorInfo): void {
    // Keep the console signal for local debugging; production logging is
    // server-side and this text never contains user data.
    console.error('Unhandled UI error', error, info.componentStack)
  }

  render(): ReactNode {
    if (!this.state.failed) {
      return this.props.children
    }

    return (
      <div className="flex min-h-screen items-center justify-center p-6">
        <div className="max-w-md space-y-4 text-center">
          <h1 className="text-2xl font-semibold">{i18n.t('errors.boundaryTitle')}</h1>
          <p className="text-muted-foreground">{i18n.t('errors.boundaryDescription')}</p>
          <Button onClick={() => window.location.reload()}>{i18n.t('errors.reload')}</Button>
        </div>
      </div>
    )
  }
}
