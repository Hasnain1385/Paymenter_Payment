<?php

namespace Paymenter\Extensions\Gateways\MultiBankQR\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Gateways\MultiBankQR\Models\MultiBankTransaction;
use Paymenter\Extensions\Gateways\MultiBankQR\Services\PaymentApprovalService;
use Paymenter\Extensions\Gateways\MultiBankQR\Filament\Resources\MultiBankTransactionResource\Pages;

if (!class_exists(\Filament\Resources\Resource::class)) {
    return;
}

class MultiBankTransactionResource extends Resource
{
    protected static ?string $model = MultiBankTransaction::class;

    protected static bool $shouldRegisterNavigation = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return false;
    }

    public static function can(string $action, ?\Illuminate\Database\Eloquent\Model $record = null): bool
    {
        return true;
    }

    public static function shouldSkipAuthorization(): bool
    {
        return true;
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Payments';
    }

    public static function getNavigationLabel(): string
    {
        return 'PakPay Verifications';
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-check-badge';
    }

    public static function getNavigationUrl(): string
    {
        return url('/admin/multibankqr/transactions');
    }

    public static function getNavigationItems(): array
    {
        if (!static::shouldRegisterNavigation()) {
            return [];
        }

        if (class_exists(\Filament\Navigation\NavigationItem::class)) {
            $item = \Filament\Navigation\NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl())
                ->isActiveWhen(fn (): bool => request()->is('admin/multibankqr/transactions*') || request()->is('extensions/multibankqr/admin/transactions*'));

            try {
                $badge = static::getNavigationBadge();
                if ($badge !== null) {
                    $item->badge($badge, color: static::getNavigationBadgeColor());
                }
            } catch (\Throwable $e) {}

            return [$item];
        }

        return [];
    }

    public static function getUrl(string $name = 'index', array $parameters = [], bool $isAbsolute = true, ?string $panel = null): string
    {
        return url('/admin/multibankqr/transactions');
    }

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationGroup = 'Payments';

    protected static ?string $navigationLabel = 'PakPay Verifications';

    protected static ?string $modelLabel = 'Payment Proof';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'multi-bank-transactions';

    public static function getNavigationBadge(): ?string
    {
        try {
            if (class_exists(MultiBankTransaction::class)) {
                $count = MultiBankTransaction::whereIn('status', [MultiBankTransaction::STATUS_PENDING_VERIFICATION, 'pending'])->count();
                return $count > 0 ? (string) $count : null;
            }
        } catch (\Throwable $e) {}

        return null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('invoice_id')
                    ->label('Invoice ID')
                    ->disabled(),
                Forms\Components\TextInput::make('amount')
                    ->label('Amount')
                    ->disabled(),
                Forms\Components\TextInput::make('currency')
                    ->label('Currency')
                    ->disabled(),
                Forms\Components\TextInput::make('bank_account_name')
                    ->label('Receiving Account')
                    ->disabled(),
                Forms\Components\TextInput::make('transaction_id')
                    ->label('Transaction ID / TRX / UTR')
                    ->disabled(),
                Forms\Components\TextInput::make('sender_name')
                    ->label('Sender Name / Mobile')
                    ->disabled(),
                Forms\Components\TextInput::make('status')
                    ->label('Status')
                    ->disabled(),
                Forms\Components\Textarea::make('admin_notes')
                    ->label('Admin Notes (Visible to Customer if Flagged)')
                    ->columnSpanFull(),
                Forms\Components\Textarea::make('decline_reason')
                    ->label('Decline Reason')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('invoice_id')
                    ->label('Invoice #')
                    ->sortable()
                    ->searchable()
                    ->weight('bold')
                    ->url(fn (MultiBankTransaction $record): string => function_exists('route') && \Illuminate\Support\Facades\Route::has('filament.admin.resources.invoices.view')
                        ? route('filament.admin.resources.invoices.view', ['record' => $record->invoice_id])
                        : "#"
                    ),
                Tables\Columns\TextColumn::make('amount')
                    ->label('Amount')
                    ->money(fn ($record) => $record->currency)
                    ->description(fn ($record) => $record->isPartial() ? 'Partial payment' : null)
                    ->sortable(),
                Tables\Columns\TextColumn::make('bank_account_name')
                    ->label('Receiving Bank')
                    ->badge()
                    ->color('info')
                    ->searchable(),
                Tables\Columns\TextColumn::make('transaction_id')
                    ->label('TRX / UTR ID')
                    ->copyable()
                    ->copyMessage('Transaction ID copied')
                    ->searchable()
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('sender_name')
                    ->label('Sender Name / No.')
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        MultiBankTransaction::STATUS_VERIFIED             => 'success',
                        'approved'                                        => 'success',
                        MultiBankTransaction::STATUS_PENDING_VERIFICATION => 'warning',
                        'pending'                                         => 'warning',
                        MultiBankTransaction::STATUS_DECLINED             => 'danger',
                        MultiBankTransaction::STATUS_FLAGGED              => 'info',
                        default                                           => 'gray',
                    })
                    ->formatStateUsing(fn ($record) => $record->getStatusLabel()),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Submitted At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                // View Screenshot Proof Action
                Action::make('viewProof')
                    ->label('View Receipt')
                    ->icon('heroicon-o-photo')
                    ->color('gray')
                    ->modalHeading(fn (MultiBankTransaction $record) => "Payment Proof for Invoice #{$record->invoice_id} (TRX: {$record->transaction_id})")
                    ->modalSubmitAction(false)
                    ->modalContent(fn (MultiBankTransaction $record) => view('multibankqr::filament.view-proof-modal', ['transaction' => $record]))
                    ->visible(fn (MultiBankTransaction $record) => !empty($record->proof_image)),

                // 1-Click Approve / Verify Action (Supports Full & Partial Amounts)
                Action::make('approve')
                    ->label('Approve Payment')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->modalHeading('Verify & Approve Payment')
                    ->modalDescription(fn (MultiBankTransaction $record) => "Confirm the amount received for Invoice #{$record->invoice_id}. If the customer paid partially or downgraded, adjust the approved amount below.")
                    ->form([
                        Forms\Components\TextInput::make('approved_amount')
                            ->label('Amount Paid (Optional to change)')
                            ->helperText('Prefilled with the full submitted amount. Change only if a partial or adjusted amount was paid.')
                            ->numeric()
                            ->minValue(0.01)
                            ->default(fn (MultiBankTransaction $record) => $record->amount)
                            ->required(false),
                        Forms\Components\Textarea::make('admin_notes')
                            ->label('Admin Note (Optional)')
                            ->placeholder('e.g. Verified partial payment or adjusted after downgrade'),
                    ])
                    ->action(function (MultiBankTransaction $record, array $data) {
                        $approvedAmt = isset($data['approved_amount']) ? (float) $data['approved_amount'] : null;
                        $note = !empty($data['admin_notes']) ? (string) $data['admin_notes'] : null;
                        $success = PaymentApprovalService::approve($record, auth()->id(), $approvedAmt, $note);
                        if ($success) {
                            $record->refresh();
                            $body = $record->isPartial()
                                ? "Partial payment of {$record->currency} " . number_format((float) $record->amount, 2) . " verified for Invoice #{$record->invoice_id}."
                                : "Invoice #{$record->invoice_id} has been manually approved and marked as PAID.";
                            Notification::make()
                                ->title($record->isPartial() ? 'Partial Payment Verified' : 'Invoice Verified & Paid')
                                ->body($body)
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Approval Failed')
                                ->body("Could not verify Invoice #{$record->invoice_id}.")
                                ->danger()
                                ->send();
                        }
                    })
                    ->visible(fn (MultiBankTransaction $record) => !$record->isVerified()),

                // Flag Issue Action
                Action::make('flag')
                    ->label('Flag Issue')
                    ->icon('heroicon-o-flag')
                    ->color('info')
                    ->form([
                        Forms\Components\Textarea::make('note')
                            ->label('Note for Customer')
                            ->placeholder('e.g. Received partial amount (PKR 3,000 instead of PKR 5,000), or TRX ID not appearing on Meezan bank statement.')
                            ->required(),
                    ])
                    ->action(function (MultiBankTransaction $record, array $data) {
                        PaymentApprovalService::flag($record, $data['note'], auth()->id());
                        Notification::make()
                            ->title('Transaction Flagged')
                            ->body('Customer will see this note on their invoice screen.')
                            ->info()
                            ->send();
                    })
                    ->visible(fn (MultiBankTransaction $record) => !$record->isVerified()),

                // Decline Action
                Action::make('decline')
                    ->label('Decline')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Textarea::make('reason')
                            ->label('Decline Reason')
                            ->placeholder('e.g. Invalid TRX ID or unverified transaction on bank statement.')
                            ->required(),
                    ])
                    ->action(function (MultiBankTransaction $record, array $data) {
                        PaymentApprovalService::decline($record, $data['reason'], auth()->id());
                        Notification::make()
                            ->title('Transaction Declined')
                            ->body("Transaction #{$record->id} marked as declined.")
                            ->danger()
                            ->send();
                    })
                    ->visible(fn (MultiBankTransaction $record) => !$record->isDeclined()),
            ]);
    }

    public static function getPages(): array
    {
        return [];
    }
}
