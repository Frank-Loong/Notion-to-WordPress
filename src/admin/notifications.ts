import { post } from '../shared/utils/ajax';
import { byId, onPress, toast } from './dom';

/** Sends to the address in the field, so that it can be tried before it is saved. */
export function initNotifications(): void {
  const input = byId<HTMLInputElement>('notify_url');
  const button = byId('foldship-test-notification');
  const update = () => {
    button.hidden = input.value.trim() === '';
  };
  input.addEventListener('input', update);
  update();
  onPress('foldship-test-notification', async () => {
    const { message } = await post<{ message: string }>('test_notification', {
      url: input.value,
    });
    toast(message, 'success');
  });
}
