import { Component, type ReactNode } from 'react'

type Props = { children: ReactNode }
type State = { message: string | null }

export class ErrorBoundary extends Component<Props, State> {
  state: State = { message: null }

  static getDerivedStateFromError(error: Error): State {
    return { message: error.message }
  }

  render() {
    if (this.state.message) {
      return <p className="loading" role="alert">Something went wrong. {this.state.message}</p>
    }

    return this.props.children
  }
}
