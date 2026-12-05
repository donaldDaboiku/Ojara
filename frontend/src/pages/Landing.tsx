import { Link } from 'react-router-dom'
import { copy } from '../copy.ts'
import styles from '../ui.module.css'

const features = [
  ['Sales', copy.sales],
  ['Shelf', copy.stock],
  ['Customers', copy.customers],
  ['Money owed', copy.debts],
  ['Costs', copy.expenses],
] as const

export default function Landing() {
  return (
    <main className={styles.page}>
      <header className={styles.hero}>
        <p className={styles.parent}>{copy.parent}</p>
        <h1 className={styles.wordmark}>{copy.brand}</h1>
        <p className={styles.tagline}>{copy.tagline}</p>
        <div className={styles.actions}>
          <Link className={styles.button} to="/register">{copy.createAccount}</Link>
          <Link className={styles.secondary} to="/login">{copy.logIn}</Link>
        </div>
      </header>
      <section className={styles.features}>
        {features.map(([title, text]) => (
          <article className={`${styles.card} ${styles.feature}`} key={title}>
            <h2>{title}</h2>
            <p>{text}</p>
          </article>
        ))}
      </section>
      <p className={styles.notice}>{copy.voice}</p>
      <footer className={styles.foot}>
        <p>{copy.parent}</p>
        <p><Link to="/diacritics">Diacritics</Link></p>
      </footer>
    </main>
  )
}
