import React, {type ReactNode} from 'react';
import styles from './styles.module.css';

// Shown at the end of installation pages, where readers decide whether to run a server.
export default function CloudCta(): ReactNode {
  return (
    <aside className={styles.cta}>
      <div>
        <p className={styles.title}>Rather not run a server?</p>
        <p className={styles.body}>
          SolidInvoice Cloud is the same open-source app, hosted and updated for you. Start on the
          Free plan, no credit card needed.
        </p>
      </div>
      <a className={`button button--primary ${styles.button}`} href="https://solidinvoice.app/register">
        Start free
      </a>
    </aside>
  );
}
