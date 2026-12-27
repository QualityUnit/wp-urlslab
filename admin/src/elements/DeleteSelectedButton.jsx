import { memo } from 'react';
import { useI18n } from '@wordpress/react-i18n';
import useTablePanels from '../hooks/useTablePanels';

import SvgIcon from './SvgIcon';

import Button from '@mui/joy/Button';
import useSelectRows from '../hooks/useSelectRows';
import useTableStore from '../hooks/useTableStore';

const emptyObject = {}; // stable reference for store selector

function DeleteSelectedButton() {
	const { __ } = useI18n();
	const slug = useTableStore( ( state ) => state.activeTable );
	const selectedRows = useSelectRows( ( state ) => state.selectedRows[ slug ] || emptyObject );
	const activatePanel = useTablePanels( ( state ) => state.activatePanel );

	if ( selectedRows && Object.keys( selectedRows ).length > 0 ) {
		return <Button
			color="danger"
			onClick={ () => activatePanel( 'deleteSelected' ) }
			startDecorator={ <SvgIcon name="trash" /> }
			sx={ { mr: 1 } }
		>{ __( 'Delete selected', 'urlslab' ) }</Button>;
	}
}

export default memo( DeleteSelectedButton );
