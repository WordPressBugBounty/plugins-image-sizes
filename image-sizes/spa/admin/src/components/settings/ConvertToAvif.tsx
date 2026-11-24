import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { toast } from 'sonner';
import { Switch } from '../ui/switch';
import { RefreshCw } from 'lucide-react';
import ConfirmPopup from '../ui/confirm-popup';
import { PluginSettings, savePluginSettings } from '../../api';

interface ConvertToAvifProps {
	settings: PluginSettings | null;
	onSave?: () => void;
}

export default function ConvertToAvif({ settings, onSave }: ConvertToAvifProps) {
	const [saving, setSaving] = useState(false);
	const [confirmOnUpload, setConfirmOnUpload] = useState(false);
	const [avifOnUpload, setAvifOnUpload] = useState(
		settings?.avif_on_upload ?? false,
	);
	const [avifSingleConvert, setAvifSingleConvert] = useState(
		settings?.avif_single_convert ?? false,
	);

	const handleSave = async () => {
		setSaving(true);
		try {
			await savePluginSettings({
				avif_on_upload: avifOnUpload,
				avif_single_convert: avifSingleConvert,
			});
			toast.success(__('Settings saved successfully.', 'image-sizes'));
			onSave?.();
		} catch {
			toast.error(__('Failed to save settings.', 'image-sizes'));
		} finally {
			setSaving(false);
		}
	};

	const handleReset = () => {
		setAvifOnUpload(false);
		setAvifSingleConvert(false);
		toast.success(__('Settings reset successfully.', 'image-sizes'));
	};

	return (
		<div className="flex flex-col">
			<div className="flex items-center justify-between pb-4 border-b border-[#E2E8F0]">
				<div>
					<h4 className="2xl:text-base lg:text-sm font-medium text-thumbpress-title">
						{__('Convert during upload', 'image-sizes')}
					</h4>
					<p className="2xl:text-sm lg:text-xs text-[#64748B] mt-1">
						{__('Automatically convert images to AVIF when they are uploaded.', 'image-sizes')}
					</p>
				</div>
				<Switch
					checked={avifOnUpload}
					onCheckedChange={(checked) => (checked ? setConfirmOnUpload(true) : setAvifOnUpload(false))}
				/>
			</div>
			<div className="flex items-center justify-between py-4 border-b border-[#E2E8F0]">
				<div>
					<h4 className="2xl:text-base lg:text-sm font-medium text-thumbpress-title">
						{__('Single image conversion', 'image-sizes')}
					</h4>
					<p className="2xl:text-sm lg:text-xs text-[#64748B] mt-1">
						{__('Convert individual images to AVIF directly from the media library.', 'image-sizes')}
					</p>
				</div>
				<Switch
					checked={avifSingleConvert}
					onCheckedChange={(checked) => setAvifSingleConvert(checked)}
				/>
			</div>

			<div className="flex items-center justify-end gap-4 pt-6">
				<button
					onClick={handleReset}
					className="px-8 py-2.5 rounded-lg border border-thumbpress-primary text-thumbpress-primary text-sm font-medium hover:bg-thumbpress-primary/5 transition-colors cursor-pointer"
				>
					{__('Reset Options', 'image-sizes')}
				</button>
				<button
					onClick={handleSave}
					disabled={saving}
					className="px-8 py-2.5 rounded-lg bg-thumbpress-primary text-white text-sm font-medium hover:bg-purple-800 transition-colors disabled:opacity-50 cursor-pointer"
				>
					{__('Save Changes', 'image-sizes')}
				</button>
			</div>
			<ConfirmPopup
				open={confirmOnUpload}
				title={__('Original files will be replaced', 'image-sizes')}
				description={__('Each image is replaced by its converted copy, including every thumbnail size. This can\'t be undone. Back up your uploads folder before you continue.', 'image-sizes')}
				confirmLabel={__('I understand, turn on', 'image-sizes')}
				cancelLabel={__('Cancel', 'image-sizes')}
				icon={<RefreshCw size={64} strokeWidth={1.5} />}
				onCancel={() => setConfirmOnUpload(false)}
				onConfirm={() => {
					setAvifOnUpload(true);
					setConfirmOnUpload(false);
				}}
			/>
		</div>
	);
}
