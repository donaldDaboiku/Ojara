import { create } from 'zustand'
import { persist } from 'zustand/middleware'

export type User = {
  id: number
  name: string
  phone: string
  email: string | null
}

export type Membership = {
  id: number
  name: string
  type: string
  role: string | null
}

type SessionState = {
  token: string | null
  user: User | null
  businesses: Membership[]
  businessId: number | null
  signIn: (token: string, user: User, businesses?: Membership[]) => void
  rememberBusiness: (business: Membership) => void
  chooseBusiness: (id: number) => void
  logout: () => void
}

export const useSession = create<SessionState>()(persist((set) => ({
  token: null,
  user: null,
  businesses: [],
  businessId: null,
  signIn: (token, user, businesses = []) => set({
    token,
    user,
    businesses,
    businessId: businesses[0]?.id ?? null,
  }),
  rememberBusiness: (business) => set((state) => ({
    businesses: [...state.businesses.filter((item) => item.id !== business.id), business],
    businessId: business.id,
  })),
  chooseBusiness: (businessId) => set({ businessId }),
  logout: () => set({ token: null, user: null, businesses: [], businessId: null }),
}), { name: 'ojara-session' }))
