import React, {type ReactNode} from 'react';
import Footer from '@theme-original/DocItem/Footer';
import type FooterType from '@theme/DocItem/Footer';
import type {WrapperProps} from '@docusaurus/types';
import {useDoc} from '@docusaurus/plugin-content-docs/client';
import PageFeedback from '@site/src/components/PageFeedback';
import CloudCta from '@site/src/components/CloudCta';

type Props = WrapperProps<typeof FooterType>;

export default function FooterWrapper(props: Props): ReactNode {
  const {metadata} = useDoc();
  // Git installs are for contributors, not people choosing where to run SolidInvoice.
  const showCta =
    metadata.id.startsWith('installation-guide/') && metadata.id !== 'installation-guide/git';

  return (
    <>
      {showCta && <CloudCta />}
      <PageFeedback />
      <Footer {...props} />
    </>
  );
}
